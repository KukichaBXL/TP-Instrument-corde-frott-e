# 0003 — Commande et workflow `order_process`

- Date : 2026-12-03
- Statut : accepté
- Étape : 9 de `PLAN.md` (exécution : `dev-symfony` puis `testeur`) ; anticipe l'étape 10 (paiement factice)

## Contexte

Le cahier des charges impose la création d'une commande depuis le panier, **dans une transaction**, avec lignes figées (snapshot `OrderItem`), et un cycle de vie piloté par la `state_machine` `order_process` (`cart` → `pending_payment` → `paid` → `shipped`, sorties `cancelled` et `refunded`) : le statut ne change **jamais** par `setStatus()`, uniquement par transitions. Le workflow doit être vérifiable par `workflow:dump order_process`.

Constats sur le code existant :

- `config/packages/workflow.yaml` : `workflows: null`. Aucune migration nécessaire : `Order`, `OrderItem` et l'index sur `order.status` existent (ADR 0001, `Version20261202093420`).
- Symfony 7.4.25 : `MethodMarkingStore` gère les `BackedEnum` (vérifié dans `vendor/symfony/workflow/MarkingStore/MethodMarkingStore.php`). En `single_state`, le getter renvoie l'enum et le store la convertit en `->value` ; au setter, le store lit par réflexion le type du 1er paramètre de `setStatus()` et, s'il s'agit d'une `BackedEnum`, appelle `OrderStatus::from($place)`. Les places doivent donc porter **exactement** les valeurs de `OrderStatus`. `Order::setStatus(OrderStatus $status, array $context = [])` convient tel quel.
- Autowiring : `FrameworkExtension` enregistre l'alias `WorkflowInterface $orderProcessStateMachine` et la cible `#[Target('order_process')]`.
- `Order::__construct()` initialise déjà `status = OrderStatus::Cart`.
- `CartService::getCart()` plafonne au stock, retire les produits absents ou en rupture et signale toute correction par `Cart::$adjusted` ; une clé de session par produit (pas de doublon de ligne, ADR 0002).
- CSRF : `submit`, `authenticate` et `logout` sont *stateless* ; tout autre identifiant de jeton utilise le stockage en session classique.
- Le gestionnaire de sessions fichier de PHP verrouille la session pendant la requête : deux POST concurrents d'une même session sont sérialisés.

## Décision

### 1. Configuration de `order_process` (`config/packages/workflow.yaml`)

```yaml
framework:
    workflows:
        order_process:
            type: state_machine
            audit_trail:
                enabled: '%kernel.debug%'
            marking_store:
                type: method
                property: status
            supports:
                - App\Entity\Order
            initial_marking: cart
            places: [cart, pending_payment, paid, shipped, cancelled, refunded]
            transitions:
                checkout: { from: cart, to: pending_payment }
                pay:      { from: pending_payment, to: paid }
                ship:     { from: paid, to: shipped }
                cancel:   { from: [cart, pending_payment], to: cancelled }
                refund:   { from: [paid, shipped], to: refunded }
```

- Places = valeurs de `OrderStatus` (chaînes, pas de `!php/enum` : lisible dans `workflow:dump`) ; un test vérifie l'égalité avec `OrderStatus::cases()`.
- `cancelled` et `refunded` sont terminales ; `shipped` n'a que `refund` comme sortie.
- Échec de paiement (étape 10) : **aucune transition**, la commande reste `pending_payment` (nouvel essai possible). Abandon : `cancel`.
- Ni `pay` après `cancel`, ni `ship` avant `pay`, ni `refund` avant paiement : impossibles par construction.
- Injection : `#[Target('order_process')] private readonly WorkflowInterface $orderProcess` (ou paramètre nommé `$orderProcessStateMachine`).

**Garantie « jamais de `setStatus()` à la main »** : `setStatus()` reste publique (exigence du marking store) et `@internal` ; elle est verrouillée par un **test d'architecture** qui échoue si `->setStatus(` apparaît dans `src/` ailleurs que dans `src/Entity/Order.php` (cf. §8). Les fixtures passent désormais par le workflow (§6).

### 2. Place `cart` : traversée, jamais persistée par le checkout

Le panier reste en session (ADR 0002). Au checkout, l'`Order` est construite en `cart` (constructeur), puis la transition `checkout` est appliquée **dans la même transaction, avant le flush** : une commande créée par le site est toujours persistée en `pending_payment`. La place `cart` est conservée pour respecter le CDC et le workflow (et une commande de démo peut y rester), sans ajouter de « panier en base ».

### 3. Service `App\Service\CheckoutService`

```php
final class CheckoutService
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly EntityManagerInterface $entityManager,
        #[Target('order_process')] private readonly WorkflowInterface $orderProcess,
    ) {}

    /** @throws CheckoutException panier vide ou ajusté (rien n'est écrit) */
    public function placeOrder(User $customer): Order;
}
```

Déroulé :

1. `$cart = $this->cartService->getCart()`.
2. **Vérifications avant toute écriture** (hors transaction, car `EntityManager::wrapInTransaction()` ferme l'EntityManager sur exception en ORM 3) :
   - panier vide → `CheckoutException::emptyCart()` ;
   - `$cart->adjusted` → `CheckoutException::cartAdjusted()` : la session est déjà corrigée par `getCart()`, le client revoit son panier avant de recommander. C'est le cas « stock insuffisant » (le plafonnement au stock se manifeste par `adjusted`).
3. `$this->entityManager->wrapInTransaction(function () use ($cart, $customer): Order { ... })` :
   - `new Order($customer)` ;
   - pour chaque `CartLine` : `$order->addItem($line->product, $line->quantity)` (snapshot + total ; une ligne par produit garantie par la session, donc la contrainte `UNIQ_ORDER_ITEM_ORDER_PRODUCT` est respectée) ;
   - `$this->orderProcess->apply($order, 'checkout')` ;
   - `persist($order)` (cascade sur les lignes) ; `wrapInTransaction` fait le `flush` et le `commit`.
4. **Après le commit** : `$this->cartService->clear()`, puis retour de l'`Order`.

`App\Exception\CheckoutException extends \DomainException` : constructeurs nommés `emptyCart()` et `cartAdjusted()`, message français affichable tel quel en flash.

**Stock : pas de verrou au checkout.** Le stock n'est ni réservé ni décrémenté à la commande ; la vérification au checkout est indicative (produits lus dans la même requête). La garantie forte est reportée au paiement (étape 10, §7) : verrou pessimiste des produits, contrôle du stock, puis décrément, dans la même transaction que `pay`.

### 4. Adresse de livraison : reportée

Le CDC ne l'exige pas et l'expédition est hors périmètre. Aucune entité, aucun embeddable, aucune migration à cette étape ; le point ouvert est conservé.

### 5. Parcours, routes et contrôle d'accès

| Route | Nom | Méthode | Rôle |
|---|---|---|---|
| `/commande` | `app_checkout` | GET | Récapitulatif en lecture seule du panier (`getCart()`, message si `adjusted`, redirection vers `app_cart` si vide) + formulaire « Confirmer la commande ». |
| `/commande` | `app_checkout_place` | POST | `#[IsCsrfTokenValid('checkout', tokenKey: '_token')]`, appelle `placeOrder($this->getUser())`. `CheckoutException` → flash `warning` + redirection `app_cart`. Succès → flash + redirection `app_order_show`. |
| `/mes-commandes` | `app_order_index` | GET | Commandes du client connecté, plus récentes d'abord (`OrderRepository::findByCustomer(User)`). |
| `/mes-commandes/{id}` | `app_order_show` | GET | `requirements: ['id' => Requirement::UUID]`, `#[MapEntity]`, `#[IsGranted(OrderVoter::VIEW, 'order')]`. Affiche le snapshot des lignes (jamais `item.product`), le total et le statut. |

- Contrôleurs maigres : `App\Controller\CheckoutController` (2 actions) et `App\Controller\OrderController` (2 actions), avec `#[IsGranted('ROLE_USER')]` au niveau de la classe.
- `security.yaml`, `access_control` : ajouter `^/commande` et `^/mes-commandes` → `ROLE_USER` (anonyme redirigé vers `/connexion`, puis renvoyé sur la page demandée grâce au *target path*).
- **`App\Security\Voter\OrderVoter`** : attribut `ORDER_VIEW`, accordé seulement si `$order->getCustomer() === $user` (comparaison des identifiants). Refus → **403** (comportement standard ; UUIDv7 non devinable). L'admin consulte les commandes via EasyAdmin (étape 11), pas via ce voter.
- Bouton « Commander » sur `/panier` : lien `<a href="{{ path('app_checkout') }}">` dans `CartLiveComponent.html.twig` quand le panier n'est pas vide (GET, pas de CSRF).
- CSRF : identifiant `checkout`, **non** ajouté à `stateless_token_ids` (jeton en session, le client est connecté).
- Double soumission : le panier est vidé après commit, donc un second POST tombe sur `emptyCart()` (flash et retour panier, aucune seconde commande) ; les POST concurrents d'une même session sont sérialisés par le verrou de session. Pas de clé d'idempotence supplémentaire.
- Étape 10 : la page `app_order_show` d'une commande `pending_payment` affichera le bouton « Payer » vers `app_payment_start` (`/paiement/{id}`) ; à l'étape 10, la redirection après checkout pourra viser directement `app_payment_start`. **Ne pas créer cette route à l'étape 9** (pas de lien mort : bouton ajouté à l'étape 10).
- Libellés de statut : méthode `OrderStatus::label(): string` (français) pour Twig.

### 6. Fixtures : statut atteint par transitions

`OrderFactory` reçoit le workflow par injection (`#[Target('order_process')] WorkflowInterface`, factory Foundry autoconfigurée comme service) et `withStatut()` applique le chemin suivant au lieu de `setStatus()` :

| Statut voulu | Transitions appliquées |
|---|---|
| `Cart` | aucune |
| `PendingPayment` | `checkout` |
| `Paid` | `checkout`, `pay` |
| `Shipped` | `checkout`, `pay`, `ship` |
| `Cancelled` | `checkout`, `cancel` |
| `Refunded` | `checkout`, `pay`, `refund` |

Le chemin est une constante privée de la factory (`match`). Chaque `apply()` reçoit le contexte `['fixtures' => true]` (sans effet à l'étape 9 ; à l'étape 10, le subscriber de `pay` l'utilisera pour ne pas envoyer d'email lors du chargement des fixtures). `withStatut()` doit rester appelé après `withLignes()` (ordre des callbacks `afterInstantiate`) ; `AppStory` est inchangé.

### 7. Anticipation de l'étape 10 (ne rien implémenter maintenant)

- `App\Payment\PaymentGatewayInterface` branchée entre la commande `pending_payment` et la passerelle : un contrôleur `PaymentController` (`app_payment_start`, `/paiement/{id}`, `OrderVoter`, statut `pending_payment` requis) demande à la passerelle l'URL de paiement ; l'implémentation factice renvoie vers `FakePaymentController`. Les retours (succès / échec / abandon) passent par un service (ex. `PaymentResultHandler`) qui applique `pay` ou `cancel` — jamais `setStatus()`.
- Application de `pay` dans `wrapInTransaction` : verrou `PESSIMISTIC_WRITE` sur les produits de la commande, contrôle du stock (guard `workflow.order_process.guard.pay` ou contrôle dans le handler), puis transition.
- Décrémentation du stock et email de confirmation : `EventSubscriber` sur `workflow.order_process.completed.pay` (CDC), décrément dans la transaction ouverte par le handler ; email ignoré si le contexte contient `fixtures`.
- Restitution de stock sur `refund` : hors périmètre (remboursement simulé non requis).

### 8. Fichiers

Créés :

- `src/Service/CheckoutService.php`
- `src/Exception/CheckoutException.php`
- `src/Controller/CheckoutController.php`
- `src/Controller/OrderController.php`
- `src/Security/Voter/OrderVoter.php`
- `templates/checkout/index.html.twig`
- `templates/order/index.html.twig`, `templates/order/show.html.twig`

Modifiés :

- `config/packages/workflow.yaml` (§1)
- `config/packages/security.yaml` (`access_control`)
- `src/Enum/OrderStatus.php` (`label()`)
- `src/Repository/OrderRepository.php` (`findByCustomer(User): list<Order>`, tri `createdAt DESC`)
- `src/Factory/OrderFactory.php` (§6)
- `templates/components/CartLiveComponent.html.twig` (lien « Commander »)
- `templates/base.html.twig` (lien « Mes commandes » pour les connectés)

Aucune migration. Vérifications : `lint:container`, `lint:yaml`, `lint:twig`, `workflow:dump order_process`, `doctrine:fixtures:load -n`, `doctrine:schema:validate`.

### 9. Tests (agent `testeur`)

Unitaires / noyau (`KernelTestCase`, sans base) — `tests/Workflow/OrderProcessTest.php` :

- places du workflow = valeurs de `OrderStatus::cases()` ; marquage initial `cart` ;
- transitions autorisées : `checkout` depuis `cart` ; `pay` depuis `pending_payment` ; `ship` depuis `paid` ; `cancel` depuis `cart` et `pending_payment` ; `refund` depuis `paid` et `shipped` ;
- transitions interdites (`can()` faux, `apply()` lève `NotEnabledTransitionException`) : `pay` depuis `cart`, `ship` depuis `pending_payment`, `cancel` depuis `paid`, toute transition depuis `cancelled` et `refunded`, `refund` depuis `pending_payment` ;
- après `apply()`, `getStatus()` renvoie bien l'enum (pas une chaîne) et `updatedAt` est renseigné.

Architecture — `tests/Architecture/NoDirectSetStatusTest.php` : aucun `->setStatus(` dans `src/` hors `src/Entity/Order.php`.

Unitaire — `tests/Security/Voter/OrderVoterTest.php` : propriétaire → accordé ; autre client → refusé ; anonyme → refusé ; attribut inconnu → abstention.

Intégration (base de test, `KernelTestCase`, session simulée poussée dans le `RequestStack`) — `tests/Service/CheckoutServiceTest.php` :

- commande créée en `pending_payment`, rattachée au client, une ligne par produit ;
- snapshot : `productName`, `productImage`, `unitPriceInCents` copiés ; modifier ensuite le prix ou le nom du produit ne change pas la ligne ;
- `totalInCents` = somme des lignes (entiers) ;
- panier vidé après succès ;
- panier vide → `CheckoutException`, aucune commande en base ;
- stock abaissé en base sous la quantité du panier → `CheckoutException` (`adjusted`), **aucune** ligne `order` / `order_item` écrite, panier corrigé en session ;
- stock non décrémenté par le checkout.

Fonctionnels (`WebTestCase`) — `tests/Controller/CheckoutControllerTest.php`, `tests/Controller/OrderControllerTest.php` :

- `GET /commande` anonyme → redirection `/connexion` ; idem `/mes-commandes` ;
- client connecté avec panier → récapitulatif, POST avec jeton valide → redirection vers `/mes-commandes/{id}`, commande visible ;
- POST sans jeton ou jeton invalide → aucune commande ;
- second POST identique → aucune seconde commande (retour panier) ;
- panier vide → redirection `/panier` ;
- `/mes-commandes/{id}` d'un autre client → 403 ; UUID inexistant → 404 ;
- `/mes-commandes` ne liste que les commandes du client connecté.

Fixtures : `doctrine:fixtures:load -n` passe et produit les 6 statuts.

## Conséquences

- Aucune commande créée par le site n'est persistée en `cart` ; la place n'est atteinte que par les données de démo.
- Le stock peut être « survendu » entre le checkout et le paiement : c'est assumé, la garantie est au paiement (étape 10). Une commande dont le stock a disparu restera `pending_payment` jusqu'à `cancel`.
- `setStatus()` reste publique : la règle repose sur `@internal`, le test d'architecture et la revue.
- Toute commande de démo traverse le workflow : à l'étape 10, le chargement des fixtures déclenchera le subscriber de `pay` (stock décrémenté, cohérent) ; l'email doit être neutralisé via le contexte `fixtures`.
- Un panier ajusté bloque la commande une fois : le client doit relire son panier puis recommander.

## Alternatives écartées

- **Panier persisté en base (`Order` en `cart`)** : doublonne la session (ADR 0002), complique la fusion à la connexion et le nettoyage des paniers abandonnés.
- **Verrou pessimiste et/ou décrément au checkout** : réserverait du stock pour des commandes jamais payées (il faudrait une expiration) ; le CDC place la décrémentation après `pay`.
- **Commander malgré un panier ajusté (quantités corrigées en silence)** : le client paierait un contenu qu'il n'a pas validé.
- **Contrôles de stock dans `wrapInTransaction`** : en ORM 3 une exception ferme l'EntityManager ; les contrôles sont faits avant d'ouvrir la transaction.
- **Adresse de livraison maintenant** (embeddable `Address` sur `Order` + migration + formulaire) : non exigée, expédition hors périmètre ; reportée.
- **404 au lieu de 403 pour la commande d'un autre** : masquerait l'existence, mais les UUIDv7 ne sont pas devinables ; le voter standard (403) est plus simple à tester.
- **Clé d'idempotence ou jeton à usage unique** : inutile, le vidage du panier et le verrou de session suffisent.
- **Places déclarées en `!php/enum`** : possible en 7.4 mais moins lisible ; l'égalité avec l'enum est vérifiée par un test.
- **Garde `workflow` sur `checkout` (panier non vide)** : redondant avec `CheckoutService`, demanderait `expression-language`.
