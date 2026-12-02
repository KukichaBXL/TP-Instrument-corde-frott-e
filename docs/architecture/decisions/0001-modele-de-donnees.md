# 0001 — Modèle de données initial

- Date : 2026-12-02
- Statut : accepté
- Détail : [database-schema.md](../database-schema.md)

## Contexte

Étape 4 de `PLAN.md` : concevoir `User`, `Product`, `Order`, `OrderItem` pour une boutique d'instruments à cordes frottées, en respectant CLAUDE.md §4.1 et §4.3 (UUIDv7, montants en centimes, `imageFilename` VARCHAR, snapshot `OrderItem`, statut piloté par le workflow `order_process`). Plusieurs questions restaient ouvertes : représentation de la catégorie d'instrument, stockage du total, comportement à la suppression d'un produit, branchement du workflow sur une enum.

## Décision

1. **Catégorie = enum PHP** `App\Enum\InstrumentCategory` (string : `violin`, `viola`, `cello`, `double_bass`, `bow`, `accessory`), colonne `product.category` indexée. Pas d'entité `Category`.
2. **Total de commande stocké** dans `Order.totalInCents` (int), sans setter : recalculé par `Order::addItem()`.
3. **`OrderItem.product` nullable, `ON DELETE SET NULL`** : supprimer un produit ne bloque pas et ne touche pas l'historique ; le snapshot (`productName`, `productImage`, `unitPriceInCents`, `quantity`) est renseigné à la construction, sans setter.
4. **`OrderItem` identifié par un entier auto-incrémenté** (jamais exposé dans une URL) ; UUIDv7 réservé à `User`, `Product`, `Order`, UUID généré dans le constructeur.
5. **Statut** : propriété `Order.status` de type `OrderStatus` (enum string, colonne `VARCHAR(20)` via `enumType`). Le workflow (`state_machine`, `marking_store: { type: method, property: status }`) s'appuie sur la prise en charge native des `BackedEnum` par le `MethodMarkingStore` de Symfony 7.4 : `getStatus(): OrderStatus` et `setStatus(OrderStatus $status, array $context = [])`, cette dernière marquée `@internal`, réservée au workflow.
6. **`Order.customer` (ManyToOne `User`) non nullable, `RESTRICT`** à la suppression.

## Conséquences

- Pas de table ni d'écran d'administration des catégories ; ajouter une catégorie = ajouter un cas d'enum (pas de migration, colonne VARCHAR). Passer plus tard à une entité exigera une migration de données.
- Le total d'une commande est lisible sans jointure (EasyAdmin, historique) ; toute modification de lignes doit passer par l'entité.
- Après suppression d'un produit, une ligne de commande n'a plus de lien vers le catalogue mais reste affichable. L'image historique peut disparaître si Vich supprime le fichier (point ouvert).
- `setStatus()` est techniquement publique (exigence du marking store) : la règle « transitions via workflow uniquement » repose sur le typage enum, la documentation `@internal` et la revue de code.
- Un compte client ayant commandé ne peut pas être supprimé tant que la question RGPD n'est pas tranchée.

## Alternatives écartées

- **Entité `Category`** : table, jointure, fixtures et CRUD supplémentaires pour une liste fermée et stable.
- **Total calculé à la volée** : impose de charger les lignes pour chaque liste de commandes, sans bénéfice puisque les lignes sont immuables.
- **`OrderItem.product` en `RESTRICT`** : empêcherait de retirer un produit vendu. **`CASCADE`** : détruirait l'historique.
- **Propriété publique `status` à visibilité asymétrique (`private(set)`)** : le marking store écrit depuis l'extérieur de la classe, ce qui échoue ; un setter public typé enum reste nécessaire.
- **Colonne `status` en chaîne libre + conversion manuelle** : inutile depuis le support natif des enums par le marking store et `enumType` de Doctrine.
