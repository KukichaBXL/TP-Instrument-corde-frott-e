# Schéma de la base de données

Modèle de données de la boutique d'instruments à cordes frottées (étape 4 de `PLAN.md`).
Décisions structurantes : [ADR 0001](decisions/0001-modele-de-donnees.md).

- SGBD : MariaDB 11.4 (`serverVersion=11.4.0-MariaDB` dans `DATABASE_URL`), Doctrine DBAL 4 / ORM 3, mapping par attributs PHP.
- Nommage : stratégie `underscore` (propriété `priceInCents` → colonne `price_in_cents`).
- Schéma modifié **uniquement par migrations** (`make:migration` + `doctrine:migrations:migrate`).

## Vue d'ensemble

```
User 1 ──── * Order 1 ──── * OrderItem * ──── 0..1 Product
                                                  │
                                       category : enum InstrumentCategory
```

| Table        | Entité                 | Clé primaire                    |
|--------------|------------------------|---------------------------------|
| `user`       | `App\Entity\User`      | UUIDv7 (`uuid`)                 |
| `product`    | `App\Entity\Product`   | UUIDv7 (`uuid`)                 |
| `order`      | `App\Entity\Order`     | UUIDv7 (`uuid`)                 |
| `order_item` | `App\Entity\OrderItem` | entier auto-incrémenté (`integer`) |

`order` est un mot réservé SQL : Doctrine le quote automatiquement dans le SQL généré (``CREATE TABLE `order` ``) ; `user` n'est pas réservé en MariaDB et n'a pas besoin de l'être. On garde ces noms de table (pas de ``#[ORM\Table(name: '`order`')]`` manuel). La migration initiale crée aussi la table `messenger_messages` (transport Doctrine de Messenger), hors de nos entités.

Les UUID utilisent le type Doctrine `uuid` (`Symfony\Bridge\Doctrine\Types\UuidType`). Avec DBAL 4, ce type crée les colonnes en `BINARY(16)` (et non en type natif `UUID` de MariaDB, ce qui exigerait un type Doctrine personnalisé). Génération : `#[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]` avec `#[ORM\GeneratedValue(strategy: 'CUSTOM')]`, ou plus simplement `$this->id = Uuid::v7()` dans le constructeur (choix retenu : **dans le constructeur**, l'identifiant existe avant le `flush`, utile pour les URLs et les tests).

## Énumérations

### `App\Enum\OrderStatus` (BackedEnum `string`)

| Cas               | Valeur            |
|-------------------|-------------------|
| `Cart`            | `cart`            |
| `PendingPayment`  | `pending_payment` |
| `Paid`            | `paid`            |
| `Shipped`         | `shipped`         |
| `Cancelled`       | `cancelled`       |
| `Refunded`        | `refunded`        |

Les valeurs sont exactement les noms des places du futur workflow `order_process` (étape 9).

### `App\Enum\InstrumentCategory` (BackedEnum `string`)

| Cas           | Valeur        | Libellé (FR)  |
|---------------|---------------|---------------|
| `Violin`      | `violin`      | Violon        |
| `Viola`       | `viola`       | Alto          |
| `Cello`       | `cello`       | Violoncelle   |
| `DoubleBass`  | `double_bass` | Contrebasse   |
| `Bow`         | `bow`         | Archet        |
| `Accessory`   | `accessory`   | Accessoire    |

Méthode `label(): string` renvoyant le libellé français (sera remplacée par une clé de traduction à l'étape 13).
Valeurs stockées en codes anglais stables, indépendants de la langue d'affichage.

**Pourquoi une enum et pas une entité `Category` :** la famille d'instruments est fermée et stable (décision du 2026-11-30), aucune page d'administration des catégories n'est demandée, et l'enum évite une table, une jointure et des fixtures supplémentaires. EasyAdmin 5 sait filtrer et afficher un champ enum (`ChoiceField`). Si un jour il faut des catégories éditables (description, image, hiérarchie), une migration vers une entité reste simple (colonne `category` → clé étrangère).

## `User` — table `user`

Implémente `UserInterface` et `PasswordAuthenticatedUserInterface` (authentification : étape 7).

| Propriété   | Type Doctrine        | SQL (MariaDB)  | Null | Contraintes / remarques |
|-------------|----------------------|----------------|------|-------------------------|
| `id`        | `uuid`               | `BINARY(16)`   | non  | PK, UUIDv7 généré dans le constructeur |
| `email`     | `string(180)`        | `VARCHAR(180)` | non  | **unique** (`UNIQ_IDENTIFIER_EMAIL`) ; `#[Assert\NotBlank]`, `#[Assert\Email]`, `#[Assert\Length(max: 180)]` ; `#[UniqueEntity('email')]` sur la classe |
| `roles`     | `json`               | `JSON` (LONGTEXT + CHECK) | non | `list<string>` ; `getRoles()` ajoute toujours `ROLE_USER` ; défaut `[]` |
| `password`  | `string(255)`        | `VARCHAR(255)` | non  | hash uniquement (jamais le mot de passe en clair) |
| `createdAt` | `datetime_immutable` | `DATETIME`     | non  | fixé dans le constructeur |

- `getUserIdentifier(): string` → `email`.
- `eraseCredentials()` : dépréciée en Symfony 7.3+ mais toujours exigée par `UserInterface` en 7.4 : implémentée vide (pas de champ `plainPassword` mappé).
- Relation inverse `orders` : **non déclarée** (inutile pour l'instant ; les commandes d'un utilisateur se lisent via `OrderRepository`).

## `Product` — table `product`

Classe annotée `#[Vich\Uploadable]` (`Vich\UploaderBundle\Mapping\Attribute`).

| Propriété       | Type Doctrine        | SQL            | Null | Contraintes / remarques |
|-----------------|----------------------|----------------|------|-------------------------|
| `id`            | `uuid`               | `BINARY(16)`   | non  | PK, UUIDv7 |
| `name`          | `string(255)`        | `VARCHAR(255)` | non  | `#[Assert\NotBlank]`, `#[Assert\Length(max: 255)]` |
| `description`   | `text`               | `LONGTEXT`     | oui  | |
| `category`      | `string(30)` + `enumType: InstrumentCategory::class` | `VARCHAR(30)` | non | index `IDX_PRODUCT_CATEGORY` (filtre catalogue) ; `#[Assert\NotNull]` |
| `priceInCents`  | `integer` (`options: ['unsigned' => true]`) | `INT UNSIGNED` | non | **centimes**, `#[Assert\PositiveOrZero]` ; jamais de `float` |
| `stock`         | `integer` (`options: ['unsigned' => true]`) | `INT UNSIGNED` | non | défaut `0`, `#[Assert\PositiveOrZero]` |
| `imageFilename` | `string(255)`        | `VARCHAR(255)` | oui  | nom de fichier seul (rempli par Vich), jamais de BLOB |
| `imageFile`     | — (non mappé)        | —              | —    | `?File`, `#[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]` ; `#[Assert\Image(maxSize: '5M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'])]` |
| `createdAt`     | `datetime_immutable` | `DATETIME`     | non  | fixé dans le constructeur |
| `updatedAt`     | `datetime_immutable` | `DATETIME`     | oui  | **obligatoire pour Vich** : `setImageFile()` le met à jour quand un fichier est fourni, sinon Doctrine ne détecte aucun changement et l'upload n'est pas déclenché |

- Pas de relation inverse vers `OrderItem` (le produit ignore ses ventes ; le snapshot vit dans `OrderItem`).
- Suppression d'un produit : autorisée même s'il a été vendu (voir `OrderItem.product`, `ON DELETE SET NULL`).

## `Order` — table `order`

| Propriété      | Type Doctrine        | SQL            | Null | Contraintes / remarques |
|----------------|----------------------|----------------|------|-------------------------|
| `id`           | `uuid`               | `BINARY(16)`   | non  | PK, UUIDv7 (sert aussi de référence publique de commande) |
| `customer`     | `ManyToOne(User)`    | `customer_id BINARY(16)` | non | côté propriétaire ; `#[ORM\JoinColumn(nullable: false)]` ; `onDelete` par défaut (**RESTRICT**) : un utilisateur ayant des commandes ne peut pas être supprimé ; pas de cascade |
| `status`       | `string(20)` + `enumType: OrderStatus::class` | `VARCHAR(20)` | non | index `IDX_ORDER_STATUS` ; initialisé à `OrderStatus::Cart` dans le constructeur |
| `totalInCents` | `integer` (`unsigned`) | `INT UNSIGNED` | non | **stocké**, recalculé par l'entité à chaque ajout de ligne (voir plus bas) |
| `items`        | `OneToMany(OrderItem, mappedBy: 'order')` | — | — | côté inverse ; `cascade: ['persist']`, `orphanRemoval: true` ; `Collection<int, OrderItem>` |
| `createdAt`    | `datetime_immutable` | `DATETIME`     | non  | fixé dans le constructeur |
| `updatedAt`    | `datetime_immutable` | `DATETIME`     | oui  | mis à jour à chaque changement de statut (par `setStatus`) |

Propriété nommée `customer` (et non `user`) pour éviter la colonne `user_id` ambiguë avec la table réservée `user` et pour la lisibilité métier.

### Statut et workflow `order_process`

- Le `MethodMarkingStore` de Symfony 7.4 sait lire et écrire une **BackedEnum** : avec `marking_store: { type: method, property: status }` et `type: state_machine`, il appelle `getStatus()` (qui renvoie `OrderStatus`, converti via `->value`) et `setStatus(OrderStatus $status, array $context = [])` (il détecte le type enum du premier paramètre et fait `OrderStatus::from()`).
- Méthodes attendues sur `Order` :
  - `getStatus(): OrderStatus` ;
  - `setStatus(OrderStatus $status, array $context = []): void` — **réservée au marking store du workflow**, documentée `@internal` (« ne jamais appeler directement : passer par `WorkflowInterface::apply()` »). Elle n'accepte pas de chaîne libre (typage enum).
- Aucun autre mutateur de statut (`markAsPaid()`, etc.).
- Les places du workflow (étape 9) seront les valeurs de l'enum : `cart`, `pending_payment`, `paid`, `shipped`, `cancelled`, `refunded`.

### Total : stocké, pas calculé à la volée

`totalInCents` est **stocké** et tenu à jour par l'entité :

- les lignes sont immuables, donc le total d'une commande validée ne change plus : le stocker fige l'archive au même titre que le snapshot ;
- tri / filtre / affichage dans EasyAdmin et dans « Mes commandes » sans charger les lignes ;
- cohérence garantie car il n'existe **pas de `setTotalInCents()`** : `addItem(OrderItem $item)` ajoute la ligne puis recalcule `totalInCents = Σ(unitPriceInCents × quantity)` en interne.

Ni frais de port, ni taxes séparées pour l'instant (prix TTC) : voir points ouverts.

## `OrderItem` — table `order_item` (snapshot immuable)

| Propriété          | Type Doctrine        | SQL            | Null | Contraintes / remarques |
|--------------------|----------------------|----------------|------|-------------------------|
| `id`               | `integer`, `GeneratedValue` | `INT AUTO_INCREMENT` | non | PK ; jamais exposé dans une URL |
| `order`            | `ManyToOne(Order, inversedBy: 'items')` | `order_id BINARY(16)` | non | **côté propriétaire** ; `#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]` |
| `product`          | `ManyToOne(Product)` | `product_id BINARY(16)` | **oui** | `#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]` : la suppression d'un produit ne bloque pas et ne détruit pas l'historique ; pas de cascade |
| `productName`      | `string(255)`        | `VARCHAR(255)` | non  | copie de `Product.name` au moment de l'achat |
| `productImage`     | `string(255)`        | `VARCHAR(255)` | oui  | copie de `Product.imageFilename` |
| `unitPriceInCents` | `integer` (`unsigned`) | `INT UNSIGNED` | non | copie de `Product.priceInCents`, **centimes** |
| `quantity`         | `integer` (`unsigned`) | `INT UNSIGNED` | non | `#[Assert\Positive]` |

- Contrainte d'unicité `UNIQ_ORDER_ITEM_ORDER_PRODUCT (order_id, product_id)` : un produit n'apparaît qu'une fois par commande (les NULL après suppression ne se gênent pas).
- **Immuabilité :** tous les champs sont renseignés par le constructeur (ou la fabrique `OrderItem::fromProduct(Order $order, Product $product, int $quantity)`), aucune méthode `set*` publique ; propriétés `private` avec getters seulement. `getLineTotalInCents(): int` est calculé (`unitPriceInCents * quantity`), non stocké.
- L'association à la commande se fait via `Order::addItem()`, qui appelle la fabrique et recalcule le total.
- Remarque : `productImage` référence un fichier de `public/uploads/products/`. Vich supprime le fichier quand le produit est supprimé ou que son image change (`delete_on_remove` / `delete_on_update`, actifs par défaut) : l'image historique d'une ligne peut donc disparaître. Voir points ouverts.

## `ContactRequest` — table `contact_request` (ADR 0008 §4)

| Propriété     | SQL                  | Null | Remarques |
|---------------|----------------------|------|-----------|
| `id`          | `INT AUTO_INCREMENT` | non  | PK |
| `name`        | `VARCHAR(100)`       | non  | |
| `email`       | `VARCHAR(180)`       | non  | |
| `subject`     | `VARCHAR(50)`        | non  | clé du choix du formulaire |
| `message`     | `LONGTEXT`           | non  | |
| `status`      | `VARCHAR(20)`        | non  | enum `ContactRequestStatus` : `new`, `read`, `processed` |
| `customer_id` | `BINARY(16)`         | oui  | FK `user`, `ON DELETE SET NULL` |
| `notified`    | `TINYINT`            | non  | email à la maison parti (`false` = échec SMTP) |
| `created_at`  | `DATETIME`           | non  | |
| `processed_at`| `DATETIME`           | oui  | renseigné par `changeStatus()` au passage à « traité » |

Index `IDX_CONTACT_REQUEST_STATUS_DATE (status, created_at)`. Aucune adresse IP. Conservation 12 mois (`app.contact_retention_months`), purge par `app:contact:purge`.

## Configuration associée

### VichUploader — `config/packages/vich_uploader.yaml`

```yaml
vich_uploader:
    db_driver: orm
    mappings:
        products:
            uri_prefix: /uploads/products
            upload_destination: '%kernel.project_dir%/public/uploads/products'
            namer: Vich\UploaderBundle\Naming\SmartUniqueNamer
```

`public/uploads/` est déjà ignoré par Git (`.gitignore`) ; le dossier est créé par Vich au premier upload. Les images de démo de l'étape 5 y seront copiées par les fixtures.

### Doctrine — `config/packages/doctrine.yaml`

`server_version` est déjà fourni par `DATABASE_URL` (`serverVersion=11.4.0-MariaDB`) : aucune modification nécessaire. Le bloc `identity_generation_preferences` PostgreSQL est sans effet sur MariaDB et peut rester.

## Points ouverts

- **Adresse de livraison / facturation :** absente du modèle. Indispensable pour un vrai envoi ; pour la sandbox, une adresse snapshot (colonnes ou `Embeddable` sur `Order`) pourra être ajoutée lors du checkout (étape 9) si besoin.
- **Snapshot client :** `Order.customer` en `RESTRICT` empêche la suppression d'un compte ayant commandé. Si une suppression de compte (RGPD) est demandée, passer à `SET NULL` + copie de l'e-mail dans `Order`.
- **Images historiques :** désactiver `delete_on_remove` / `delete_on_update` pour le mapping `products`, ou copier l'image au moment de l'achat, si l'image des anciennes commandes doit rester affichable.
- **Taxes, frais de port, devise :** prix TTC en euros implicites ; aucune colonne dédiée.
- **Produit actif / brouillon :** pas de champ `isActive` ; un produit retiré de la vente doit être supprimé ou mis en stock 0.
