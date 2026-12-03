# 0005 — Back-office EasyAdmin

- Date : 2026-12-03
- Statut : accepté
- Étape : 11 de `PLAN.md` (exécution : `admin-crud` → `dev-symfony` → `testeur` → `verificateur`, audit `auditeur-securite` recommandé) ; prolonge les ADR 0001, 0003 et 0004

## Contexte

L'étape 11 demande un dashboard EasyAdmin, un CRUD `Product` (image via Vich), `User`, et `Order` en lecture seule avec transitions de workflow, le tout réservé à `ROLE_ADMIN`. Plusieurs points ouverts de `.claude/MEMORY.md` y sont rattachés : ne jamais exposer `pay`, audit B1 / B2 / B3 de l'étape 10, suppression des images par Vich (snapshot `OrderItem.productImage`), cache Liip, `Order.customer` en `RESTRICT`.

Constats sur le code existant :

- `easycorp/easyadmin-bundle` v5.10.4, routes `config/routes/easyadmin.yaml` (`type: easyadmin.routes`, URL « jolies ») ; aucun contrôleur dans `src/Controller/Admin/`.
- `security.yaml` : `access_control` `^/admin` → `ROLE_ADMIN` déjà présent ; `role_hierarchy` `ROLE_ADMIN: ROLE_USER` ; la déconnexion (`app_logout`) n'accepte que `POST` avec CSRF.
- EasyAdmin 5 : `Action::renderAsForm()` rend l'action en `<form method="POST">` **sans jeton CSRF** ; le lien de déconnexion du menu utilisateur est un lien `GET` (`LogoutUrlGenerator`), donc en 405 ici. `#[IsGranted]` sur le `DashboardController` ne protège pas les routes des `CrudController` (chacune est une route distincte).
- `MoneyField` s'appuie sur `MoneyType` dont l'option `input` vaut `float` par défaut : sans `input: integer`, le formulaire produit un `float`.
- `#[IsCsrfTokenValid]` (Symfony 7.4) accepte `tokenSource: IsCsrfTokenValid::SOURCE_QUERY`.
- Vich : `delete_on_update` et `delete_on_remove` valent `true` par défaut ; la case « supprimer » de `VichImageType` (`allow_delete`, `true` par défaut) supprime le fichier sans condition. Le namer `SmartUniqueNamer` donne un nom nouveau à chaque upload.
- `PaymentResultHandler::lockAndCheckStock()` verrouille les produits par `refresh()` ; Doctrine ORM 3 (`BasicEntityPersister::refresh`) ne lève rien si la ligne a disparu : l'objet garde son ancien stock (audit B2).
- `OrderConfirmationMailer::sendScheduled()` construit l'email hors du `try` et ne rattrape que `TransportExceptionInterface` (B1) ; le contexte de log contient l'exception, dont le message SMTP peut citer l'adresse du destinataire (B3).
- `User` n'a pas de `__toString()` ; `OrderStatus::label()` et `InstrumentCategory::label()` existent.

## Décision

### 1. Accès

- `App\Controller\Admin\DashboardController` : `#[AdminDashboard(routePath: '/admin', routeName: 'admin')]` et `#[IsGranted('ROLE_ADMIN')]`. `index()` redirige vers la liste des commandes (`AdminUrlGenerator`), sans template de tableau de bord.
- `#[IsGranted('ROLE_ADMIN')]` aussi sur **chaque** `CrudController` et sur `OrderTransitionController` (défense en profondeur, en plus de l'`access_control` `^/admin` inchangé).
- Menu : Commandes, Produits, Utilisateurs, « Retour à la boutique » (`app_home`). `configureUserMenu()` → `disableLogoutLink()` : la déconnexion se fait depuis la boutique (formulaire POST existant).
- Anonyme sur `/admin` → 302 vers `/connexion` ; `ROLE_USER` → 403 (vérifié par test).

### 2. CRUD `Product`

- Champs : `name`, `category` (`ChoiceField` sur `InstrumentCategory`, libellés `label()`, requis), `description`, `priceInCents` (`MoneyField` `setCurrency('EUR')`, `setStoredAsCents(true)`, **`setFormTypeOption('input', 'integer')`**), `stock` (`IntegerField`), `imageFile` (`VichImageType`, formulaires seulement, `allow_delete: false`, `download_uri: false`), `imageFilename` (`ImageField`, `setBasePath('uploads/products')`, index et détail seulement), `id` / `createdAt` / `updatedAt` en lecture seule (détail).
- Actions : toutes, **suppression comprise** (le modèle l'a prévue : `OrderItem.product` en `SET NULL`, ADR 0001). Le panier ignore déjà les produits supprimés ; une commande `pending_payment` qui en contient est refusée au paiement (§5).
- Vich, mapping `products` : `delete_on_update: false`, `delete_on_remove: false`. Les anciens fichiers restent sur le disque : le snapshot `OrderItem.productImage` reste affichable.
- Cache Liip : rien à faire. `SmartUniqueNamer` donne un nouveau nom à chaque upload, donc une nouvelle entrée de cache ; l'ancienne reste valide pour l'ancien fichier, toujours présent.

### 3. CRUD `User`

- Pages : index, détail, édition. **Pas de création** (inscription publique) **ni de suppression** (`Order.customer` en `RESTRICT` → erreur 500 ; la suppression RGPD reste un point ouvert).
- Champs : `email` (affichage seul), `roles` (`ChoiceField` multiple, seul choix `ROLE_ADMIN` « Administrateur », `ROLE_USER` restant implicite), `createdAt` (affichage). **Aucun champ mot de passe.**
- Sur sa propre fiche, le champ `roles` est **désactivé** (`setDisabled(true)` quand l'entité éditée est l'utilisateur connecté) : un champ désactivé n'est pas soumis par le formulaire Symfony, l'administrateur ne peut donc pas se retirer `ROLE_ADMIN`.

### 4. CRUD `Order` (lecture seule) et transitions

- Pages : index et détail. `NEW`, `EDIT`, `DELETE` et `BATCH_DELETE` désactivés. Tri par défaut `createdAt` décroissant.
- Champs : `id`, `customer.email` (pas d'`AssociationField`, `User` n'a pas de `__toString()`), `status` (affichage du `label()`, jamais éditable), `totalInCents` (`MoneyField`, centimes), `createdAt`, `updatedAt` ; au détail, `items` avec un template `admin/order/items.html.twig` affichant le snapshot (`productName`, `unitPriceInCents`, `quantity`, `lineTotalInCents`).
- Transitions exposées : **`ship`, `cancel`, `refund` uniquement.** `pay` et `checkout` ne le sont jamais (liste blanche dans le service, exigence de route, aucun bouton).
- `App\Service\AdminOrderTransitioner` :
  - `public const TRANSITIONS = ['ship', 'cancel', 'refund'];`
  - `apply(Order $order, string $transition): bool` : `\InvalidArgumentException` si la transition n'est pas dans la liste ; sinon `wrapInTransaction` → `refresh($order, LockMode::PESSIMISTIC_WRITE)` → `can()` ? `apply()` et `true` : `false`.
  - Même verrou que `PaymentResultHandler` : une annulation admin et un paiement simultanés sont sérialisés ; le second voit un statut qui ne convient plus (`NotPayable` côté paiement, `false` côté admin).
- `App\Controller\Admin\OrderTransitionController` (contrôleur Symfony ordinaire, mince) :
  - `#[Route('/admin/transitions-commande/{id}/{transition}', name: 'app_admin_order_transition', requirements: ['id' => Requirement::UUID, 'transition' => 'ship|cancel|refund'], methods: ['POST'])]`, `#[IsGranted('ROLE_ADMIN')]` ;
  - `#[IsCsrfTokenValid(new Expression('"admin_order_" ~ args["transition"] ~ "_" ~ args["order"].getId()'), tokenKey: '_token', tokenSource: IsCsrfTokenValid::SOURCE_QUERY)]` ;
  - appelle le service, message flash (succès / « transition impossible dans l'état actuel »), redirection vers le détail EasyAdmin (`AdminUrlGenerator`, dashboard et contrôleur explicites).
- Boutons dans `OrderCrudController` (page détail) : `Action::new(...)->renderAsForm()->linkToRoute('app_admin_order_transition', fn (Order $o): array => [..., '_token' => <jeton>])->displayIf(fn (Order $o): bool => $orderProcess->can($o, '<t>'))`, jeton produit par `CsrfTokenManagerInterface` injecté. Le jeton figure dans l'URL d'action du formulaire POST : même compromis que le lien de déconnexion de Symfony ; il est lié à la session, à la commande et à la transition.
- Effets métier : **aucun en dehors du changement de statut.**
  - `cancel` (depuis `pending_payment`) : le stock n'a jamais été décrémenté (ADR 0003 / 0004), rien à restituer.
  - `refund` (depuis `paid` ou `shipped`) : **pas de remise en stock automatique** (un article expédié n'est pas forcément revenu ; l'admin ajuste le stock à la main), aucun appel à la passerelle (paiement factice), aucun email.
  - `ship` : aucun email.

### 5. Correction B2 — produit supprimé pendant le paiement

- `ProductRepository::lockByIds(list<Uuid> $ids): array<string, Product>` : une seule requête DQL `WHERE p.id IN (:ids) ORDER BY p.id ASC` (UUID en binaire, comme `findIndexedByIds`), `setLockMode(LockMode::PESSIMISTIC_WRITE)` et `setHint(Query::HINT_REFRESH, true)`, résultat indexé par RFC 4122.
- `PaymentResultHandler::lockAndCheckStock()` remplace sa boucle de `refresh()` par cet appel ; si le nombre de produits trouvés diffère du nombre attendu → `false` (issue `OutOfStock`, commande laissée en `pending_payment`, aucun email). L'ordre par identifiant est conservé (le tri binaire des UUIDv7 suit le tri de leur forme RFC 4122).
- Dans l'autre sens, une suppression lancée pendant un paiement attend le verrou de ligne et s'applique après le commit (`SET NULL` sur les lignes) : le snapshot reste intact.

### 6. Corrections B1 et B3 — email de confirmation

- Dans `OrderConfirmationMailer::sendScheduled()`, la construction de l'email et l'envoi passent dans le `try`, qui rattrape `\Throwable` : après le commit, aucune erreur d'email (transport, Twig, adresse invalide) ne transforme un paiement validé en 500.
- Le log ne contient plus l'exception : contexte `['order' => (string) $order->getId(), 'exception_class' => $exception::class]`, jamais le message (qui peut citer l'adresse du client).

### 7. Schéma

Aucune migration : seules la configuration Vich et du code changent.

## Alternatives écartées

- **Actions EasyAdmin `linkToCrudAction()` avec `#[AdminRoute]`** pour les transitions : EasyAdmin n'ajoute aucun jeton CSRF à `renderAsForm()`, il aurait fallu vérifier le jeton à la main dans le `CrudController` ; un contrôleur dédié avec `#[IsCsrfTokenValid]` est plus court et testable isolément.
- **Template `crud/detail` surchargé avec des formulaires et un jeton en champ caché** : évite le jeton dans l'URL mais duplique le rendu des actions et l'affichage conditionnel déjà fournis par `displayIf()`.
- **Interdire la suppression de `Product`** (retrait par stock à 0) : contredit le `SET NULL` voulu par l'ADR 0001 et laisse B2 latent pour toute suppression future ; la correction §5 est locale et peu coûteuse.
- **Ajouter `Product.isActive`** : nouvelle colonne, filtrage du catalogue et du panier : hors périmètre.
- **Remise en stock au `refund`** : suppose un retour physique ; à décider avec une vraie gestion des retours.
- **Champ mot de passe non mappé dans le CRUD `User`** : complexité (hachage dans `persistEntity` / `updateEntity`) sans besoin exprimé ; création de compte par l'inscription publique.
- **Verrou optimiste (`#[ORM\Version]`) sur `Product`** contre l'écrasement du stock par un formulaire admin ouvert pendant un paiement : migration et gestion du conflit dans EasyAdmin ; laissé en point ouvert.
- **Invalidation explicite du cache Liip** : inutile avec des noms de fichiers uniques.

## Conséquences

- `pay` reste atteignable uniquement par `PaymentResultHandler` (et les fixtures) : verrou, contrôle de stock, décrément et email sont préservés ; le test d'architecture `NoDirectSetStatusTest` reste valable.
- Les fichiers images remplacés ou de produits supprimés s'accumulent dans `public/uploads/products/` (et leurs miniatures en cache) : acceptable pour un bac à sable, un nettoyage des orphelins non référencés par `Product` ni `OrderItem` pourra venir plus tard.
- Le remboursement ne touche ni le stock ni la passerelle ; avec Stripe il faudra une opération de remboursement côté passerelle (évolution de `PaymentGatewayInterface`, nouvel ADR).
- Un formulaire d'édition de produit ouvert avant un paiement peut réécrire l'ancien stock à l'enregistrement (lost update) : risque accepté dans le bac à sable.
- Jeton CSRF invalide sur la route de transition → 302 vers `/connexion` (comportement déjà constaté au checkout et au paiement), aucune transition appliquée.
- `framework.default_locale` vaut `en` : les libellés intégrés d'EasyAdmin s'afficheront en anglais ; le choix de la langue de l'interface d'administration reste ouvert.
