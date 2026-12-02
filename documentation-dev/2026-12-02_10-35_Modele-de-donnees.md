# Modèle de données (étape 4)

- **Date** : 2026-12-02 10:35
- **Branche** : feature/05-modele-donnees

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, corrections de `database-schema.md` (`eraseCredentials()`, `BINARY(16)`, quoting, `messenger_messages`), rédaction de la fiche, mise à jour de la mémoire |
| architecte | opus | Conception du schéma, `database-schema.md`, ADR 0001, décision ajoutée dans `MEMORY.md` — OK |
| dev-symfony | sonnet | Enums, entités, repositories, mapping Vich `products` — OK (écart signalé : `eraseCredentials()` toujours exigée par `UserInterface` en 7.4, implémentée vide) |
| migrations | sonnet | `make:migration`, relecture du SQL, `migrate`, `schema:validate` — OK (écarts : UUID en `BINARY(16)` et non en `UUID` natif ; table `messenger_messages` incluse) |
| verificateur | haiku | Lints, PHPUnit, `schema:validate`, `migrations:status`, contrôles `strict_types` / `float` — OK (suite PHPUnit vide) |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docs/architecture/database-schema.md` — créé
- `docs/architecture/decisions/0001-modele-de-donnees.md` — créé
- `src/Enum/OrderStatus.php` — créé
- `src/Enum/InstrumentCategory.php` — créé
- `src/Entity/User.php` — créé
- `src/Entity/Product.php` — créé
- `src/Entity/Order.php` — créé
- `src/Entity/OrderItem.php` — créé
- `src/Repository/UserRepository.php` — créé
- `src/Repository/ProductRepository.php` — créé
- `src/Repository/OrderRepository.php` — créé
- `src/Repository/OrderItemRepository.php` — créé
- `migrations/Version20261202093420.php` — créé
- `config/packages/vich_uploader.yaml` — modifié
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié (étape 4 cochée)
- `documentation-dev/2026-12-02_10-35_Modele-de-donnees.md` — créé

## Résumé des changements

- Catégorie d'instrument en enum `InstrumentCategory` (violon, alto, violoncelle, contrebasse, archet, accessoire) ; statut de commande en enum `OrderStatus`.
- `User`, `Product`, `Order` identifiés par UUIDv7 (généré dans le constructeur, colonne `BINARY(16)`) ; `OrderItem` à id entier.
- Montants, stock et quantités en `INT UNSIGNED` ; `Order.totalInCents` stocké, recalculé par `Order::addItem()`.
- `OrderItem` immuable (`fromProduct()`, aucun setter), produit `ON DELETE SET NULL`, unicité `(order_id, product_id)`.
- `Order::setStatus()` `@internal`, réservée au marking store du futur workflow `order_process`.
- Upload d'images : mapping Vich `products` vers `public/uploads/products/` (`SmartUniqueNamer`).
- Migration unique appliquée ; schéma synchronisé.

## Raison

Étape 4 de `PLAN.md` : poser le modèle de données conforme à CLAUDE.md §4.1 et §4.3 avant les fixtures (étape 5).

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig`, `lint:yaml`, `doctrine:schema:validate`, `doctrine:migrations:status` OK ; `strict_types` présent partout, aucun `float`. Réserve : PHPUnit ne contient aucun test.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « Décisions » (ligne de l'architecte + précision `BINARY(16)`), « Points ouverts » mis à jour.

## Message de commit proposé

```
feat: ajouter le modèle de données (entités, enums, migration, ADR 0001)
```
