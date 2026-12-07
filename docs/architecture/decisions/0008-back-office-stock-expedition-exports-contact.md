# 0008 — Back-office opérationnel : mouvements de stock, expédition et remboursement, clients et exports, messages de contact

- Date : 2026-12-07
- Statut : accepté le 2026-12-07 (l'utilisateur a validé toutes les recommandations des « Points à trancher »)
- Périmètre : enrichissement du back-office choisi par l'utilisateur le 2026-12-07 ; lots 3 à 6 du plan d'implémentation (l'espace client est traité par l'ADR 0007, dont dépend l'adresse de livraison)
- Remplace partiellement : ADR 0005 §4 (boutons de transition en POST avec jeton CSRF dans l'URL, « aucun effet hors statut », pas de remise en stock au `refund`, pas d'email) ; ADR 0006 (message de contact « aucune copie ni stockage »)
- Prolonge : ADR 0004 (verrous, emails après commit), ADR 0005 §5 (`ProductRepository::lockByIds`)

## Contexte

Points ouverts de `.claude/MEMORY.md` traités : aucun moyen d'ajuster le stock d'un produit existant (champ désactivé en édition), remboursement sans remise en stock, aucun email à l'expédition, jeton CSRF des transitions dans l'URL, pas de borne haute sur prix et stock, messages de contact non conservés.

Constats sur le code :

- Le stock ne bouge qu'à deux endroits : saisie à la création (EasyAdmin, via `Product::setStock()`) et `OrderPaidSubscriber` (`Product::decreaseStock()` sur `completed.pay`, dans la transaction de `PaymentResultHandler` qui a déjà verrouillé commande puis produits triés).
- `AdminOrderTransitioner::apply(Order, string)` : liste blanche `ship|cancel|refund`, `wrapInTransaction`, `refresh(PESSIMISTIC_WRITE)`, `can()` puis `apply()` sans contexte.
- `OrderFactory::withStatut()` applique les transitions avec le contexte `['fixtures' => true]`, hors transaction explicite, avant la persistance de la commande.
- `PaymentResultHandler::handle()` n'envoie les emails programmés que pour `Paid` et les jette sinon.
- `DashboardStats::LOW_STOCK_THRESHOLD = 3`, `ProductRepository::findAccessoriesLowStock()` : alerte limitée aux accessoires (un instrument est une pièce unique, stock 1).
- Une autre mission modifie en ce moment le design d'EasyAdmin (`DashboardController`, `*CrudController`, `admin.css`, `templates/admin/`) : les lots 3 à 6 touchent les mêmes fichiers.
- Un `PESSIMISTIC_WRITE` hors transaction lève `TransactionRequiredException` : le code appelé en fixtures ne doit pas verrouiller lui-même.

## Décision

### 1. Mouvements de stock (lot 3)

**Entité `App\Entity\StockMovement`** (table `stock_movement`), immuable (constructeurs nommés, aucun setter) :

| Champ | Type | Remarque |
|---|---|---|
| `id` | INT auto-incrémenté | journal interne, jamais exposé côté client |
| `product` | ManyToOne `Product` NULL, `ON DELETE SET NULL` | index composite (`product_id`, `created_at`) |
| `product_name` | VARCHAR(255) | snapshot (l'historique survit à la suppression du produit) |
| `type` | VARCHAR(20), enum `App\Enum\StockMovementType` | `initial`, `sale`, `adjustment`, `refund_restock` |
| `quantity` | INT **signé**, ≠ 0 | variation (négative pour une vente) |
| `stock_after` | INT UNSIGNED | stock résultant |
| `reason` | VARCHAR(30) NULL, enum `App\Enum\StockAdjustmentReason` | `reception`, `inventory`, `damage`, `customer_return`, `other` ; ajustements seulement |
| `comment` | VARCHAR(255) NULL | obligatoire si `reason = other` |
| `related_order` | ManyToOne `Order` NULL, `ON DELETE SET NULL` (colonne `order_id`) | ventes et remises en stock |
| `author` | ManyToOne `User` NULL, `ON DELETE SET NULL` | administrateur (ajustement, saisie initiale) |
| `created_at` | DATETIME_IMMUTABLE | |

**`Product`** :

- `low_stock_threshold` SMALLINT UNSIGNED NULL : `null` = pas d'alerte (instruments, pièces uniques) ; migration : `3` pour la catégorie accessoire (valeur actuelle de `DashboardStats`). `Product::isLowStock(): bool`.
- `increaseStock(int)` à côté de `decreaseStock(int)` ; bornes `Assert\LessThanOrEqual(100000)` sur `stock` et `Assert\LessThanOrEqual(100000000)` sur `priceInCents` (1 000 000 €), qui ferment le point d'audit « `unsigned int` → 500 ».
- `ProductRepository::findLowStock(int $limit)` (`low_stock_threshold IS NOT NULL AND stock <= low_stock_threshold`) remplace `findAccessoriesLowStock()` ; `DashboardStats` s'y branche (à coordonner avec la mission design).

**Service `App\Service\Stock\StockManager`** — seul point de modification du stock après création :

- `recordInitial(Product, ?User)` : appelé par l'entity listener Doctrine `App\Doctrine\ProductInitialStockListener` (`prePersist` sur `Product`, si `stock > 0`) ; `prePersist` est déclenché à l'appel de `persist()`, hors `flush`, donc l'admin **et** Foundry passent par là. Auteur = `Security::getUser()` s'il s'agit d'un `User`.
- `recordSale(Order)` : appelé par `OrderPaidSubscriber` (qui délègue désormais le décrément) ; **ne verrouille pas** (les produits sont déjà verrouillés par `PaymentResultHandler` ; en fixtures, aucune transaction).
- `restockOrder(Order)` : remise en stock de chaque ligne dont le produit existe encore (lignes à produit supprimé ignorées), mouvements `refund_restock` ; **ne verrouille pas** (l'appelant transactionnel l'a fait, §2).
- `adjust(Product, StockAdjustment $data, User $author): StockAdjustmentOutcome` : ouvre sa propre transaction, `ProductRepository::lockByIds([$id])` (verrou `PESSIMISTIC_WRITE` + `HINT_REFRESH`, comme ADR 0005), contrôle `0 ≤ stock + delta ≤ 100000`, applique et journalise. Pas d'exception métier dans la transaction (style ADR 0004) : issues `Applied`, `WouldBeNegative`, `ExceedsMaximum`, `ProductGone`.
- DTO `App\Dto\Admin\StockAdjustment` (`readonly class`) : `delta` (`NotEqualTo(0)`, `Range(-100000, 100000)`), `reason` (enum, requis), `comment` (≤ 255, requis si `other`, `Assert\Expression` ou `Callback`).
- Test d'architecture : aucun `->setStock(`, `->decreaseStock(`, `->increaseStock(` dans `src/` hors `src/Entity/Product.php` et `src/Service/Stock/` (EasyAdmin et Foundry passent par l'accesseur de propriété, pas par un appel littéral).

**Back-office** :

- Produit, page détail : action « Ajuster le stock » → formulaire dédié (GET/POST, CSRF natif du formulaire Symfony), via une route `#[AdminRoute]` sur `ProductCrudController` (à vérifier dans la documentation d'EasyAdmin 5 installée ; repli : contrôleur Symfony mince sous `/admin/produits/{id}/ajuster-stock`, `#[IsGranted('ROLE_ADMIN')]`, comme `OrderTransitionController`). Le champ `stock` reste désactivé en édition.
- Produit, page détail : les 20 derniers mouvements (template de champ) et action « Historique » vers la liste des mouvements filtrée sur le produit (`AdminUrlGenerator`, paramètre `filters`).
- `StockMovementCrudController` : index et détail seulement (ni création, ni édition, ni suppression), tri `createdAt` décroissant, filtres produit (`EntityFilter`), type (`ChoiceFilter`), date (`DateTimeFilter`) ; `#[IsGranted('ROLE_ADMIN')]`.
- Alerte stock faible : badge dans l'index produit (template de champ `stock`), filtre « Stock faible » (filtre personnalisé), bloc du tableau de bord. `low_stock_threshold` éditable dans le formulaire produit. Pas d'email d'alerte.
- Migration de reprise : un mouvement `initial` par produit existant à `stock > 0` (`INSERT ... SELECT`, auteur `NULL`, commentaire « Reprise de l'existant »).

### 2. Expédition, annulation, remboursement, note interne (lot 4)

**Colonnes `order`** (toutes NULL) : `paid_at`, `shipped_at`, `cancelled_at`, `refunded_at` (DATETIME_IMMUTABLE), `shipping_carrier` VARCHAR(30) (enum `App\Enum\Carrier`), `tracking_number` VARCHAR(100), `refund_reason` VARCHAR(255), `internal_note` TEXT.

- Horodatages renseignés par `Order::setStatus()` (déjà réservé au marking store, ADR 0001) selon le statut atteint : tous les chemins (paiement, admin, fixtures) en bénéficient. Migration : reprise depuis `updated_at` pour le statut courant (approximation documentée).
- `Order::recordShipment(Carrier, ?string $trackingNumber)` et `Order::recordRefundReason(?string)` : refusent (`\LogicException`) si les données existent déjà ou si le statut ne convient pas ; `Order::setInternalNote(?string)` (≤ 5000) ; aucune autre écriture.
- Enum `Carrier` (`label()`) : Colissimo, Chronopost, DHL Express, UPS, FedEx, transporteur spécialisé, remise en main propre ; numéro de suivi obligatoire sauf remise en main propre (liste à confirmer).

**Données transportées par le contexte de transition** (le workflow reste le seul moyen de changer le statut) :

- DTO `readonly` `App\Dto\Admin\ShipmentData` (`carrier`, `trackingNumber`) et `RefundData` (`reason` ≤ 255 facultatif, `restock` bool — voir « Points à trancher ») ;
- `AdminOrderTransitioner` : `ship(Order, ShipmentData): bool`, `cancel(Order): bool`, `refund(Order, RefundData): bool`, construits sur une méthode privée commune (transaction, `refresh(PESSIMISTIC_WRITE)`, `can()`, `apply($order, $t, $context)`). Pour `refund` avec remise en stock : après le verrou de la commande, `lockByIds()` sur les produits triés (même ordre que le paiement : commande puis produits, pas d'interblocage). Après le commit : `OrderMailer::sendScheduled()` ; sur exception : `discardScheduled()`. La liste blanche `TRANSITIONS` est conservée ; `pay` n'est toujours jamais exposé.
- Listeners (`App\EventSubscriber\OrderLifecycleSubscriber`) :
  - `workflow.order_process.transition.ship` : `recordShipment()` depuis `context['shipment']`, **`\LogicException` si absent** (toute expédition a ses données, fixtures comprises) ;
  - `workflow.order_process.transition.refund` : `recordRefundReason()` depuis `context['refund']` (absent toléré : motif nul, remise en stock par défaut) ;
  - `workflow.order_process.completed.refund` : `StockManager::restockOrder()` si `restock` ;
  - `completed.ship`, `completed.cancel`, `completed.refund` : programmation de l'email correspondant, sauf contexte `fixtures`.
- `OrderPaidSubscriber` : décrément délégué à `StockManager::recordSale()`, email de confirmation inchangé.

**Emails** : `OrderConfirmationMailer` devient `App\Mailer\OrderMailer` (`schedule(Order, OrderEmail)`, enum `OrderEmail` : `Confirmation`, `Shipped`, `Cancelled`, `Refunded`), mêmes garanties (envoi après commit, `try` sur `\Throwable`, log sans message ni adresse, `ResetInterface`). Templates `emails/order_{shipped,cancelled,refunded}.{html,txt}.twig` (transporteur, numéro de suivi, adresse de livraison snapshot de l'ADR 0007, montant remboursé = `totalInCents`). `PaymentResultHandler` envoie désormais **tout** ce qui a été programmé après un commit réussi (l'annulation par abandon produit un email d'annulation, si confirmé) et jette sur exception.

**Interface admin** : les boutons POST à jeton dans l'URL sont remplacés par trois pages-formulaires (GET affiche, POST applique, CSRF dans le corps), routes `#[AdminRoute]` sur `OrderCrudController` (« Expédier », « Annuler », « Rembourser », affichées par `displayIf(can())`) ; `OrderTransitionController` et la route `app_admin_order_transition` sont supprimés (point ouvert « jeton dans l'URL » levé). « Note interne » : page-formulaire, service `App\Service\Admin\OrderNoteUpdater`. La note n'apparaît **jamais** côté client ni dans les emails.

**Côté client** : `order/show.html.twig` affiche transporteur, numéro de suivi et dates ; jamais `internal_note` ni `refund_reason`.

**Fixtures** : `OrderFactory::withStatut()` ajoute au contexte un `ShipmentData` de démonstration et un `RefundData` (remise en stock) ; les mouvements `sale` et `refund_restock` des fixtures sont donc créés, sans email.

### 3. Clients et exports (lot 5)

- Fiche client (`UserCrudController`, détail) : prénom, nom, téléphone, inscription, nombre de commandes, **total dépensé** (somme de `totalInCents` des statuts `paid` et `shipped` ; `refunded` exclu), date de dernière commande, adresses, 10 dernières commandes, messages de contact. Calcul par `App\Service\Admin\CustomerSummaryProvider` (une requête agrégée `OrderRepository::summarizeCustomer(User)`, DTO `readonly` `CustomerSummary`, entiers en centimes). Recherche : email, prénom, nom.
- Filtres commandes : statut (`ChoiceFilter`, enum), `createdAt` et `paidAt` (`DateTimeFilter`), client (`EntityFilter`, libellé email), transporteur et pays de livraison (`ChoiceFilter`), montant via un filtre personnalisé `App\Admin\Filter\MoneyCentsFilter` (saisie en euros par `MoneyType` `divisor: 100`, `input: integer`, comparaison en centimes). Index `IDX_ORDER_CREATED_AT` sur `order.created_at`.
- Exports CSV (`GET`, `ROLE_ADMIN`, actions globales `#[AdminRoute]`) :
  - commandes : **mêmes filtres et recherche que la liste** (`createIndexQueryBuilder()` avec le `SearchDto` et les filtres du contexte), colonnes : référence, date, statut, email, nom, quantité d'articles, total (`1234,56`), total en centimes, pays, code postal, ville, transporteur, suivi, dates de paiement et d'expédition ; ni rue, ni téléphone (minimisation) ;
  - produits : référence, nom, catégorie, luthier, prix (`1234,56`), prix en centimes, stock, seuil, sélection.
  - `App\Export\CsvStreamer` : `StreamedResponse`, BOM UTF-8, séparateur `;`, `fputcsv(..., escape: '')`, `Content-Disposition: attachment; filename="commandes-AAAAMMJJ-HHMM.csv"`, `Cache-Control: no-store` ; lecture par `Query::toIterable()` en hydratation scalaire (aucune entité gardée en mémoire).
  - `App\Export\CsvCellSanitizer::text()` : toute cellule issue d'une saisie (noms, emails, villes, noms de produits, numéros de suivi) commençant par `=`, `+`, `-`, `@`, tabulation ou retour chariot est préfixée par `'` ; les cellules numériques produites par l'application ne sont pas modifiées.
  - `App\Export\MoneyFormatter::centsToDecimal(int): string` (`intdiv` / `%`, jamais de `float`).
  - Journal `info` à chaque export : identifiant de l'admin, type, nombre de lignes (aucune donnée personnelle).

### 4. Messages de contact (lot 6)

**Entité `App\Entity\ContactRequest`** (table `contact_request`) : `id` INT auto, `name` VARCHAR(100), `email` VARCHAR(180), `subject` VARCHAR(50) (clé du choix du formulaire), `message` TEXT, `status` VARCHAR(20) enum `App\Enum\ContactRequestStatus` (`new`, `read`, `processed`), `customer` ManyToOne `User` NULL `ON DELETE SET NULL`, `notified` BOOLEAN (email à la maison parti ou non), `created_at`, `processed_at` NULL ; index (`status`, `created_at`). Aucune adresse IP stockée. `ContactRequest::changeStatus()` renseigne `processed_at`.

- `App\Service\ContactRequestHandler::submit(ContactMessage, ?User): void` : persiste et `flush` **d'abord**, puis `ContactMailer::send()` et met à jour `notified`. Le visiteur voit un succès dès que le message est enregistré (un échec SMTP n'est plus une erreur pour lui).
- `ContactController` : limiteur `contact_form` et pot de miel inchangés (pot de miel rempli → rien n'est stocké) ; utilisateur connecté → lien `customer`, nom et email préremplis.
- Admin `ContactRequestCrudController` : index (filtres statut et date, recherche nom / email / objet, tri décroissant), détail, édition **du seul statut**, suppression autorisée (droit à l'effacement), pas de création. Compteur des messages `new` dans le menu (à coordonner avec la mission design).
- RGPD : commande `app:contact:purge` (`--dry-run`) supprimant les messages plus anciens que `app.contact_retention_months` (proposition : 12) ; mention d'information sous le formulaire (finalité, durée, droit d'accès et d'effacement via le formulaire lui-même).

### 5. Invariants préservés

Montants en centimes `int` partout (exports compris) ; UUIDv7 pour `Product`, `Order`, `User` (et `Address`, ADR 0007) ; snapshot `OrderItem` et adresse de livraison intacts ; statut modifié uniquement par `order_process` (aucune place ni transition ajoutée, `NoDirectSetStatusTest` inchangé) ; `PaymentGatewayInterface` inchangée (le remboursement reste local, sans appel de passerelle) ; verrous dans l'ordre commande puis produits triés.

## Alternatives écartées

- **Stock recalculé comme somme des mouvements** (sans colonne `stock`) : requête d'agrégat à chaque lecture du catalogue et du panier, verrouillage plus délicat ; le journal reste un historique, `Product.stock` la valeur de référence.
- **Listener Doctrine `onFlush` qui déduit les mouvements des changements de `stock`** : implicite, sans motif ni commande associée, difficile à tester.
- **Écrire les données d'expédition dans le contrôleur avant la transition** : contournable par d'autres chemins (fixtures, futur webhook) ; le listener `transition.ship` exige les données pour toute expédition.
- **Places ou transitions supplémentaires** (`partially_refunded`, `returned`) : hors périmètre ; remboursement total uniquement.
- **Conserver les boutons POST de l'ADR 0005** et ajouter des formulaires à côté : deux mécanismes pour la même chose, jeton toujours dans l'URL.
- **Historique de notes (entité `OrderNote`)** : non demandé ; une note unique suffit.
- **Export complet ignorant les filtres** : moins utile ; l'export filtré réutilise la requête de la liste.
- **Bundle d'export tiers** : quelques classes suffisent et la protection contre l'injection CSV reste maîtrisée.
- **Marquer un message « lu » à l'ouverture du détail** : effet de bord sur un GET ; le statut est changé explicitement.
- **Seuil global unique** : alerterait sur tous les instruments (stock 1).

## Conséquences

- Les lots 3 à 6 modifient `ProductCrudController`, `OrderCrudController`, `UserCrudController`, `DashboardController`, `DashboardStats` et des templates `admin/` : ils démarrent **après** la fusion de la mission design EasyAdmin en cours.
- Tests existants à adapter : transitions admin (routes et formulaires), `OrderPaidSubscriberTest`, `PaymentResultHandlerTest` (email d'annulation), `OrderConfirmationMailerTest` (renommage), `ContactControllerTest` (stockage), `AppStoryTest` (mouvements, données d'expédition).
- Le remboursement remet le stock à jour mais n'appelle aucune passerelle ; avec Stripe, une méthode de remboursement sur `PaymentGatewayInterface` fera l'objet d'un nouvel ADR.
- Le risque de « lost update » de l'ADR 0005 disparaît pour le stock (édition désactivée, ajustement sous verrou).
- Données personnelles nouvelles en base (messages de contact) : purge à planifier en préproduction.

## Points à trancher (utilisateur)

1. Remboursement : remise en stock **toujours** automatique (demande initiale) ou case « remettre en stock » **cochée par défaut** dans le formulaire de remboursement (**recommandé** : un article expédié n'est pas forcément revenu ni revendable).
2. Email d'annulation aussi quand le client abandonne le paiement factice (**recommandé : oui**, tout `cancel` hors fixtures).
3. Liste des transporteurs et numéro de suivi obligatoire sauf remise en main propre (**recommandé**).
4. Export des commandes filtré par la liste (**recommandé**) ; colonnes sans rue ni téléphone (**recommandé**).
5. Durée de conservation des messages de contact (**proposé : 12 mois**) ; purge par commande manuelle (**recommandé** pour le bac à sable) ou `symfony/scheduler` (nécessite un worker).
6. Ajustement de stock par variation signée + motif (**recommandé**) ou par saisie de la quantité inventoriée.
7. Seuil d'alerte par produit, vide = pas d'alerte (**recommandé**), ou seuil global.
8. Note interne unique (**recommandé**) ou historique de notes datées.
