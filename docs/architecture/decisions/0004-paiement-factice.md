# 0004 — Paiement factice

- Date : 2026-12-03
- Statut : accepté
- Étape : 10 de `PLAN.md` (exécution : `dev-symfony` → `testeur` → `auditeur-securite`) ; prolonge l'ADR 0003 (§7)

## Contexte

Le cahier des charges impose un écran de paiement simulé à 3 boutons (Succès → `pay`, Échec → message flash et retour au checkout, Abandon → `cancelled`), caché derrière une `PaymentGatewayInterface` qui permettra de passer plus tard à Stripe Test Mode (composant Webhook) sans toucher aux contrôleurs. Après `pay`, un `EventSubscriber` sur `workflow.order_process.completed.pay` décrémente le stock et envoie un email de confirmation visible dans Mailpit.

Constats sur le code existant :

- `order_process` est en place (ADR 0003) ; `CheckoutService` persiste les commandes en `pending_payment` sans réserver ni décrémenter le stock ; `CheckoutController::place()` redirige vers `app_order_show` (commentaire « Étape 10 »).
- `OrderFactory::withStatut()` applique `pay` avec le contexte `['fixtures' => true]` ; `CompletedEvent::getContext()` existe (`HasContextTrait`). Les stocks de démo (`ProductFactory::catalogue()`) couvrent toutes les lignes des commandes `paid` / `shipped` / `refunded` de `AppStory` (index 12 : stock 60 pour 3, etc.) : le décrément au chargement des fixtures reste cohérent.
- `config/packages/messenger.yaml` route `SendEmailMessage` vers le transport `async` (Doctrine) : sans worker, l'email ne partirait jamais vers Mailpit. `.env` : `MAILER_DSN=smtp://mailer:1025` ; `.env.test` ne redéfinit pas `MAILER_DSN` (les tests enverraient vers Mailpit).
- `symfony/expression-language` est installé (utilisable dans `#[IsCsrfTokenValid]`).
- ORM 3 : `EntityManager::refresh($entity, LockMode::PESSIMISTIC_WRITE)` disponible ; une exception dans `wrapInTransaction()` ferme l'EntityManager.
- `Product` n'a que `setStock()` ; aucune méthode métier de décrément.

## Décision

### 1. Contrat de passerelle — `App\Payment\PaymentGatewayInterface`

```php
interface PaymentGatewayInterface
{
    /** URL vers laquelle rediriger le client pour payer cette commande (pending_payment). */
    public function createPaymentUrl(Order $order): string;
}
```

- Une seule méthode : la passerelle ne fait que **démarrer** le paiement. L'interprétation du résultat est commune à toutes les passerelles et vit dans `PaymentResultHandler` (§3) : la passerelle factice l'appelle depuis `FakePaymentController`, une future passerelle Stripe l'appellera depuis un consommateur Webhook (`#[AsRemoteEventConsumer]`), sans modifier `PaymentController` ni le handler.
- `App\Payment\FakePaymentGateway implements PaymentGatewayInterface` : renvoie `UrlGeneratorInterface::generate('app_fake_payment_show', ['id' => $order->getId()])` (URL relative interne, aucune redirection ouverte).
- Alias explicite dans `config/services.yaml` :
  ```yaml
  App\Payment\PaymentGatewayInterface: '@App\Payment\FakePaymentGateway'
  ```
  Basculer vers Stripe = ajouter `StripePaymentGateway` et changer cet alias (ou le surcharger dans un bloc `when@<env>`). L'alias explicite est préféré à `#[AsAlias]` pour que le point de bascule soit visible dans la configuration.

### 2. Résultats et issues — enums `App\Payment\PaymentResult` et `App\Payment\PaymentOutcome`

- `PaymentResult: string` (ce que la passerelle rapporte) : `Success = 'succes'`, `Failure = 'echec'`, `Abandon = 'abandon'` (valeurs = segment d'URL du contrôleur factice).
- `PaymentOutcome` (ce que le handler a fait) : `Paid`, `Failed`, `Cancelled`, `OutOfStock`, `NotPayable`.

### 3. Service `App\Payment\PaymentResultHandler`

```php
final class PaymentResultHandler
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Target('order_process')] private readonly WorkflowInterface $orderProcess,
        private readonly OrderConfirmationMailer $confirmationMailer,
    ) {}

    public function handle(Order $order, PaymentResult $result): PaymentOutcome;
}
```

Déroulé, **tout dans `wrapInTransaction()`, sans lever d'exception métier** (l'issue est renvoyée, ce qui évite la fermeture de l'EntityManager) :

1. `$this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE)` : verrou `SELECT … FOR UPDATE` sur la ligne `order` et relecture du statut en base. C'est la **protection contre le rejeu et le double clic** : deux traitements concurrents d'une même commande sont sérialisés, le second relit le statut déjà modifié.
2. Statut différent de `PendingPayment` → `NotPayable` (aucune écriture). Le contrôle explicite du statut s'ajoute à `can()` car `cancel` est aussi permis depuis `cart`.
3. Selon `$result` :
   - `Failure` → `Failed` : **aucune transition**, aucune écriture (la commande reste `pending_payment`, nouvel essai possible — ADR 0003 §1).
   - `Abandon` → `apply($order, 'cancel')` → `Cancelled`. Aucun mouvement de stock (il n'a jamais été décrémenté).
   - `Success` :
     - verrouiller les produits des lignes **un par un, triés par identifiant** (ordre constant, évite les interblocages) avec `refresh($product, LockMode::PESSIMISTIC_WRITE)`. *Ne pas* utiliser une requête DQL verrouillée sans `Query::HINT_REFRESH` : les produits déjà présents dans l'identity map garderaient leur ancien stock ;
     - une ligne dont `product` est `null` (produit supprimé, `SET NULL`) ou dont `stock < quantity` → `OutOfStock`, **aucune transition** ;
     - sinon `apply($order, 'pay')` → `Paid` (le subscriber §4 décrémente le stock dans cette même transaction).
4. Après `wrapInTransaction()` (donc **après le commit**) : si l'issue est `Paid`, `$this->confirmationMailer->sendScheduled()` ; sinon `discardScheduled()`. Si la transaction lève une exception (erreur SQL), `discardScheduled()` dans un `try/finally` puis l'exception remonte : aucun email ne part pour un paiement non validé.

**Stock insuffisant au paiement : refus, la commande reste `pending_payment`** (pas d'annulation automatique). Le client est informé par flash ; il peut réessayer si le stock revient ou abandonner (`cancel`) depuis l'écran de paiement. Cohérent avec l'ADR 0003 (« restera `pending_payment` jusqu'à `cancel` »).

### 4. Après paiement — `App\EventSubscriber\OrderPaidSubscriber`

Écoute `workflow.order_process.completed.pay` (exigence du CDC), méthode `onOrderPaid(CompletedEvent $event)` :

1. Pour chaque ligne de `$event->getSubject()` : produit non nul → `$product->decreaseStock($item->getQuantity())`. Pas de flush ni de transaction ici : le subscriber s'exécute de façon synchrone dans la transaction ouverte par le handler (ou par Foundry pour les fixtures) ; l'écriture part au flush de celle-ci.
2. Si le contexte ne contient pas `fixtures` (`($event->getContext()['fixtures'] ?? false) !== true`) : `$this->confirmationMailer->schedule($order)`. **L'email est programmé, pas envoyé** : il ne partira qu'après le commit (§3.4).

Nouvelle méthode métier `Product::decreaseStock(int $quantity): void` : lève `\InvalidArgumentException` si `$quantity < 1`, `\DomainException` si `$quantity > $this->stock` (garde-fou : le handler a déjà vérifié sous verrou, cette exception signale un bug et ferait échouer toute la transaction). `setStock()` est conservé (admin, factories).

### 5. Email de confirmation — `App\Mailer\OrderConfirmationMailer`

- Service avec tampon interne (`list<Order>`), implémente `Symfony\Contracts\Service\ResetInterface` (tampon vidé entre deux requêtes / messages) ; méthodes `schedule(Order)`, `sendScheduled()`, `discardScheduled()`, `reset()`.
- `sendScheduled()` construit pour chaque commande un `TemplatedEmail` : expéditeur `%app.mailer_from%` (paramètre dans `config/services.yaml`, valeur `'Boutique cordes frottées <boutique@exemple.test>'`, injecté par `#[Autowire]`), destinataire `$order->getCustomer()->getEmail()`, sujet « Confirmation de votre commande du JJ/MM/AAAA », gabarits `templates/emails/order_confirmation.html.twig` et `.txt.twig`, contexte `['order' => $order]`.
- Contenu : **uniquement le snapshot** (`productName`, `unitPriceInCents|price`, `quantity`, `lineTotalInCents|price`, `totalInCents|price`) et un lien `url('app_order_show', {id: order.id})` (seul contexte d'envoi : une requête HTTP, l'URL absolue est donc correcte). Pas d'image dans l'email.
- Échec SMTP : `TransportExceptionInterface` capturée et journalisée (`LoggerInterface`, niveau `error`, identifiant de commande) ; le paiement reste validé (la commande est payée en base), pas d'exception remontée au client.

**Envoi synchrone** : dans `config/packages/messenger.yaml`, **supprimer** la ligne de routage `Symfony\Component\Mailer\Messenger\SendEmailMessage: async` (les routages Notifier restent). Le mailer envoie alors directement vers Mailpit, sans worker. En test, `.env.test` reçoit `MAILER_DSN=null://null` (aucune connexion SMTP, `MailerAssertionsTrait` fonctionne avec le transport `null`).

### 6. Contrôleurs, routes et accès

| Route | Nom | Méthode | Rôle |
|---|---|---|---|
| `/paiement/{id}` | `app_payment_start` | GET | `PaymentController::start()`. `#[IsGranted(OrderVoter::VIEW, 'order')]`. Statut ≠ `pending_payment` → flash `warning` « Cette commande n'est pas en attente de paiement. » + redirection `app_order_show`. Sinon `redirect($gateway->createPaymentUrl($order))`. Aucune écriture (GET sans effet de bord pour la passerelle factice). |
| `/paiement-factice/{id}` | `app_fake_payment_show` | GET | `FakePaymentController::show()`. Même voter ; statut ≠ `pending_payment` → même flash + redirection. Affiche le bandeau « Paiement simulé — aucune donnée bancaire n'est demandée, aucun débit », le total et 3 formulaires POST. |
| `/paiement-factice/{id}/{result}` | `app_fake_payment_submit` | POST | `FakePaymentController::submit(Order $order, PaymentResult $result)` (`requirements: ['result' => 'succes|echec|abandon']`, résolution native de l'enum). Même voter + CSRF lié à la commande. Appelle `PaymentResultHandler::handle()` puis traduit l'issue (tableau ci-dessous). |

- `{id}` : `requirements: ['id' => Requirement::UUID]`, `#[MapEntity(id: 'id')]` ; `#[IsGranted('ROLE_USER')]` au niveau des deux classes ; `security.yaml` `access_control` : ajouter `{ path: ^/paiement, roles: ROLE_USER }` (couvre aussi `/paiement-factice`).
- **CSRF** : `#[IsCsrfTokenValid(new Expression('"fake_payment_" ~ args["order"].getId()'), tokenKey: '_token')]` ; le gabarit génère `csrf_token('fake_payment_' ~ order.id)` (même jeton pour les 3 boutons, inutilisable pour une autre commande). Identifiant non ajouté à `stateless_token_ids` (jeton en session, client connecté).
- **Garde-fou de passerelle** : `FakePaymentController` reçoit `PaymentGatewayInterface` et lève `createNotFoundException()` si l'implémentation active n'est pas `FakePaymentGateway`. Le jour où l'alias pointe vers Stripe, les routes factices répondent 404 sans autre modification. **Décision : la passerelle factice reste active dans tous les environnements** (dev, test, préproduction) : le site entier est un bac à sable (mise en production hors périmètre du CDC) ; le bandeau l'annonce. À revoir si une mise en production réelle est envisagée.
- **Double clic / rejeu** : garanti côté serveur par le verrou de commande (§3.1) et par le verrou de session PHP ; un second « Succès » renvoie `NotPayable`. Côté interface, `data-turbo-submits-with="Traitement…"` sur les boutons (confort, non porteur de sécurité).

Traduction des issues dans `submit()` (toutes en redirection vers `app_order_show`, réponse obligatoire après un POST Turbo) :

| Issue | Flash | Statut final |
|---|---|---|
| `Paid` | `success` « Paiement accepté. Un email de confirmation vous a été envoyé. » | `paid` |
| `Failed` | `danger` « Paiement refusé : fonds insuffisants (simulation). Vous pouvez réessayer. » | `pending_payment` |
| `Cancelled` | `info` « Paiement abandonné : la commande a été annulée. » | `cancelled` |
| `OutOfStock` | `warning` « Stock insuffisant pour au moins un article : le paiement n'a pas été effectué. » | `pending_payment` |
| `NotPayable` | `warning` « Cette commande n'est pas en attente de paiement. » | inchangé |

**« Retour au checkout » = page de la commande `app_order_show`**, qui affiche le bouton « Payer » tant que la commande est `pending_payment`. Le panier ayant été vidé à la commande, `/commande` (`app_checkout`) n'aurait plus de contenu : la commande en attente est le checkout à reprendre.

### 7. Parcours modifié

- `CheckoutController::place()` : succès → flash `success` « Commande enregistrée : procédez au paiement. » + redirection `app_payment_start` (au lieu de `app_order_show`).
- `templates/order/show.html.twig` : si `order.pendingPayment`, lien « Payer » (`<a href="{{ path('app_payment_start', {id: order.id}) }}">`, GET).
- `Order::isPendingPayment(): bool` (lecture seule, `OrderStatus::PendingPayment === $this->status`) pour Twig et les contrôleurs.
- Étape 11 (EasyAdmin) : **ne pas proposer la transition `pay`** dans l'admin (elle contournerait le verrou, le contrôle de stock et l'envoi de l'email) ; `ship`, `cancel`, `refund` seulement.

### 8. Schéma, workflow, fixtures

- **Aucune migration** (méthodes PHP uniquement ; pas de colonne de version ni de table de paiement).
- `config/packages/workflow.yaml` **inchangé** (pas de garde : contrôle de stock dans le handler, sous verrou).
- Fixtures : `pay` appliqué par `OrderFactory` décrémente le stock des produits des commandes `paid`, `shipped`, `refunded` (stocks suffisants, vérifié) ; aucun email (contexte `fixtures`). `refund` ne restitue pas de stock (hors périmètre, ADR 0003).

### 9. Fichiers

Créés :

- `src/Payment/PaymentGatewayInterface.php`
- `src/Payment/FakePaymentGateway.php`
- `src/Payment/PaymentResult.php`, `src/Payment/PaymentOutcome.php`
- `src/Payment/PaymentResultHandler.php`
- `src/EventSubscriber/OrderPaidSubscriber.php`
- `src/Mailer/OrderConfirmationMailer.php`
- `src/Controller/PaymentController.php`
- `src/Controller/FakePaymentController.php`
- `templates/payment/fake.html.twig`
- `templates/emails/order_confirmation.html.twig`, `templates/emails/order_confirmation.txt.twig`

Modifiés :

- `src/Entity/Product.php` (`decreaseStock()`)
- `src/Entity/Order.php` (`isPendingPayment()`)
- `src/Controller/CheckoutController.php` (redirection, flash)
- `templates/order/show.html.twig` (bouton « Payer »)
- `config/services.yaml` (alias de passerelle, paramètre `app.mailer_from`)
- `config/packages/messenger.yaml` (suppression du routage `SendEmailMessage`)
- `config/packages/security.yaml` (`access_control` `^/paiement`)
- `.env.test` (`MAILER_DSN=null://null`)

Vérifications : `lint:container`, `lint:yaml config/`, `lint:twig templates/`, `debug:router | grep paiement`, `debug:container App\Payment\PaymentGatewayInterface`, `doctrine:schema:validate`, `doctrine:fixtures:load -n`, puis parcours manuel et email visible sur `http://localhost:8025`.

### 10. Tests (agent `testeur`) — les 73 tests existants restent verts

À adapter : `tests/Controller/CheckoutControllerTest.php` — la redirection après commande vise désormais `/paiement/{id}`.

Unitaires :

- `tests/Entity/ProductTest.php` : `decreaseStock()` décrémente ; quantité ≤ 0 → `InvalidArgumentException` ; quantité > stock → `DomainException`, stock inchangé.
- `tests/Payment/FakePaymentGatewayTest.php` (`KernelTestCase`) : l'URL vaut `/paiement-factice/{id}` ; le service `PaymentGatewayInterface` du conteneur est une `FakePaymentGateway`.

Intégration (`KernelTestCase`, base de test, Foundry) :

- `tests/Payment/PaymentResultHandlerTest.php` : `Success` → `Paid`, statut `paid`, stock décrémenté de chaque quantité, 1 email ; `Failure` → `Failed`, statut et stock inchangés, 0 email ; `Abandon` → `Cancelled`, stock inchangé, 0 email ; stock abaissé sous la quantité → `OutOfStock`, statut `pending_payment`, **aucun** décrément (y compris sur les autres lignes), 0 email ; produit supprimé (ligne à `product` nul) → `OutOfStock` ; commande déjà `paid` ou `cancelled` → `NotPayable` ; deux `Success` successifs → un seul décrément, 1 seul email.
- `tests/EventSubscriber/OrderPaidSubscriberTest.php` : `apply('pay')` avec `['fixtures' => true]` → stock décrémenté, aucun email programmé ni envoyé ; sans contexte → email programmé (envoyé seulement après `sendScheduled()`).
- `tests/Mailer/OrderConfirmationMailerTest.php` : expéditeur `app.mailer_from`, destinataire = client, corps contenant le `productName` du snapshot (modifier le nom du produit avant envoi ne change pas l'email) et le total formaté ; `discardScheduled()` → 0 email.
- `tests/Fixtures/AppStoryTest.php` (compléter) : après chargement, stock des produits des commandes payées / expédiées / remboursées diminué des quantités (ex. index 12 : 57) ; 0 email.

Fonctionnels (`WebTestCase`, `MailerAssertionsTrait` : `assertEmailCount`, `getMailerMessage`, `assertEmailAddressContains`, `assertEmailHtmlBodyContains`) — `tests/Controller/PaymentControllerTest.php`, `tests/Controller/FakePaymentControllerTest.php` :

- anonyme sur `/paiement/{id}` et `/paiement-factice/{id}` → redirection `/connexion` ;
- `/paiement/{id}` d'une commande `pending_payment` → redirection `/paiement-factice/{id}` ; écran avec 3 boutons ;
- commande d'un autre client : GET et POST → 403, statut et stock inchangés ;
- commande non `pending_payment` (`paid`, `cancelled`) : GET → redirection `app_order_show` + flash ; POST « Succès » → `NotPayable`, rien ne change ;
- Succès → redirection `/mes-commandes/{id}`, flash succès, statut `paid`, stock décrémenté, `assertEmailCount(1)`, destinataire = client ;
- Échec → redirection `/mes-commandes/{id}`, flash « fonds insuffisants », statut `pending_payment`, stock inchangé, `assertEmailCount(0)`, bouton « Payer » présent ;
- Abandon → statut `cancelled`, stock inchangé, 0 email, bouton « Payer » absent ;
- jeton CSRF absent, invalide ou généré pour une autre commande → aucun changement de statut ni de stock, 0 email ;
- `result` hors liste (`/paiement-factice/{id}/gratuit`) → 404 ;
- double POST « Succès » → second : flash `NotPayable`, un seul décrément, 1 seul email au total ;
- stock abaissé avant « Succès » → flash stock insuffisant, `pending_payment`, aucun décrément, 0 email ;
- parcours complet : panier → `/commande` POST → `/paiement/{id}` → écran factice → Succès.

Architecture : `NoDirectSetStatusTest` doit rester vert (aucun `setStatus()` ajouté).

### 11. Points d'attention pour `auditeur-securite`

- IDOR : voter sur les 3 routes, y compris le POST ; jeton CSRF lié à l'identifiant de commande.
- Course et rejeu : verrou `PESSIMISTIC_WRITE` sur la commande puis sur les produits triés ; relecture du statut sous verrou ; aucun décrément hors `pay`.
- Passerelle factice active en préproduction (décision assumée, site bac à sable) : n'importe quel client connecté peut « payer » ; garde 404 si l'alias change.
- Redirection : `createPaymentUrl()` ne renvoie qu'une URL interne ; la future passerelle Stripe devra s'en tenir à une URL d'hôte connu.
- Email : contenu issu du snapshot, autoéchappement Twig en HTML, aucun en-tête construit à partir d'une saisie libre (nom de produit = donnée admin) ; pas d'email avant commit.
- `GET /paiement/{id}` sans effet de bord ; méthodes HTTP restreintes ; aucune donnée bancaire saisie ni stockée.
- Journalisation des échecs SMTP sans données personnelles au-delà de l'identifiant de commande.
- `pay` à ne pas exposer dans EasyAdmin (étape 11).

## Conséquences

- Le stock n'est garanti qu'au paiement ; une commande peut rester `pending_payment` indéfiniment (stock épuisé, paiement jamais repris). Pas d'expiration automatique (point ouvert).
- L'envoi d'email est déclenché par le subscriber mais exécuté par le handler après commit : appliquer `pay` hors `PaymentResultHandler` (hors fixtures) programmerait un email qui ne partirait pas. `pay` n'est donc appliqué que par le handler et par les fixtures.
- Envoi synchrone : la requête de paiement attend Mailpit (négligeable en dev) ; un SMTP lent en préproduction ralentirait la réponse. Passer en async plus tard demande un worker Messenger (`devops`).
- Le transport `async` reste configuré pour Notifier, inutilisé.
- Basculer vers Stripe : nouvelle classe + alias + consommateur Webhook appelant `PaymentResultHandler` ; `PaymentController`, `CheckoutController` et le handler ne changent pas.

## Alternatives écartées

- **Envoyer l'email directement dans le subscriber** : il partirait avant le commit ; une erreur SQL au flush laisserait un client prévenu d'un paiement annulé.
- **Email via Messenger async + worker** : exige un worker dans `compose.yaml` et la table `messenger_messages` ; l'email n'apparaîtrait dans Mailpit qu'avec le worker lancé. `DispatchAfterCurrentBusStamp` ne s'applique qu'à l'intérieur d'un handler de bus.
- **Garde `workflow.order_process.guard.pay` pour le stock** : évaluée aussi par `can()` hors verrou ; le contrôle sous verrou dans le handler suffit et reste explicite.
- **Décrémenter le stock dans le handler** : le CDC impose le subscriber sur `completed.pay` ; les fixtures en profitent sans code dédié.
- **Annuler automatiquement la commande si le stock manque** : perte de la commande pour un manque peut-être temporaire ; le client garde la main (réessayer ou abandonner).
- **Retour vers `/commande` en cas d'échec** : le panier est vide après la commande ; la page de la commande en attente est le vrai point de reprise.
- **Verrou optimiste (colonne `version`)** : migration et gestion d'exception en plus, pour un gain nul face au verrou pessimiste déjà prévu (ADR 0003).
- **Requête DQL verrouillée pour les produits** : sans `HINT_REFRESH`, les entités déjà chargées gardent un stock périmé.
- **Trois routes POST distinctes ou jeton CSRF unique `fake_payment`** : l'enum en paramètre de route garde une seule action ; un jeton lié à la commande empêche la réutilisation d'un formulaire d'une commande à l'autre.
- **Routes factices limitées à `when@dev`** : la préproduction doit permettre la démonstration du parcours complet.
- **`#[AsAlias]` sur `FakePaymentGateway`** : fonctionne, mais le point de bascule serait caché dans une classe plutôt que dans la configuration.
- **Entité `Payment` (traces de tentatives)** : non exigée ; migration et modèle supplémentaires sans besoin fonctionnel.
