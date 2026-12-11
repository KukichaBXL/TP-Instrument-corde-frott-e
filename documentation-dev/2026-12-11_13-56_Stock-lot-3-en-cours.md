# Mouvements de stock (ADR 0008, lot 3) — EN COURS, non vérifié

- **Date** : 2026-12-11 13:56
- **Branche** : feature/16-EspaceClient (à committer sur `feature/17-BackOffice-stock`, voir plus bas)

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, rédaction de la fiche, mise à jour de `.claude/MEMORY.md` |
| dev-symfony | sonnet | implémentation du lot 3 (voir résumé) ; PHPStan, CS-Fixer et lints OK ; suite complète non relancée après ses deux derniers correctifs |
| migrations | sonnet | migration `Version20261211123504` créée et appliquée en dev ; **arrêté avant la fin** (contrôles de cohérence, fixtures et PHPUnit non rapportés) à la demande de l'utilisateur, qui reprend le travail chez lui |

**Échecs et reprises** : `migrations` interrompu par la session principale (arrêt de la journée), sans compte rendu.

## Fichier(s) modifié(s)

- `assets/styles/admin.css` — modifié
- `migrations/Version20261211123504.php` — créé
- `src/Admin/Filter/LowStockFilter.php` — créé
- `src/Controller/Admin/DashboardController.php` — modifié
- `src/Controller/Admin/ProductCrudController.php` — modifié
- `src/Controller/Admin/StockMovementCrudController.php` — créé
- `src/Doctrine/ProductInitialStockListener.php` — créé
- `src/Dto/Admin/StockAdjustment.php` — créé
- `src/Entity/Product.php` — modifié
- `src/Entity/StockMovement.php` — créé
- `src/Enum/StockAdjustmentReason.php` — créé
- `src/Enum/StockMovementType.php` — créé
- `src/EventSubscriber/OrderPaidSubscriber.php` — modifié
- `src/Factory/ProductFactory.php` — modifié
- `src/Form/StockAdjustmentFormType.php` — créé
- `src/Repository/ProductRepository.php` — modifié
- `src/Repository/StockMovementRepository.php` — créé
- `src/Service/Admin/DashboardStats.php` — modifié
- `src/Service/Stock/StockAdjustmentOutcome.php` — créé
- `src/Service/Stock/StockManager.php` — créé
- `templates/admin/dashboard.html.twig` — modifié
- `templates/admin/field/stock.html.twig` — modifié
- `templates/admin/field/stock_delta.html.twig` — créé
- `templates/admin/field/stock_movements.html.twig` — créé
- `templates/admin/stock/adjust.html.twig` — créé
- `tests/Service/Admin/DashboardStatsTest.php` — modifié
- `documentation-dev/2026-12-11_13-56_Stock-lot-3-en-cours.md` — créé

## Résumé des changements

- `StockMovement` immuable (`initial`, `sale`, `refund_restock`, `adjustment`), `StockManager` seul à modifier le stock (`recordInitial` via listener `prePersist`, `recordSale` depuis `OrderPaidSubscriber`, `restockOrder` prêt pour le lot 4, `adjust` sous `lockByIds`).
- Écran d'ajustement en back-office (`admin_product_adjust_stock`, variation signée + motif, commentaire obligatoire si « Autre »), historique des mouvements (CRUD lecture seule + 20 derniers sur le détail produit).
- `Product.low_stock_threshold` (vide = aucune alerte) : badge, filtre « Stock faible », bloc du tableau de bord ; bornes stock ≤ 100000, prix ≤ 100000000 centimes, seuil ≤ 1000.
- Migration : table `stock_movement`, colonne `low_stock_threshold`, reprise (seuil 3 pour les accessoires, un mouvement `initial` par produit en stock).

## Reste à faire pour finir le lot 3

1. `migrations` : vérifier `migrate prev` / `migrate`, `doctrine:schema:validate`, recharger les fixtures, contrôler stock = somme des mouvements et l'intégrité du compte admin, lancer PHPUnit complet.
2. `testeur` : tests du lot 3 (liste dans le compte rendu de `dev-symfony` : architecture « stock modifié seulement par `StockManager` », `StockMovement`, `StockManager`, listener, DTO, écrans admin, filtre, tableau de bord, paiement → mouvement `sale`, `AppStory`).
3. `verificateur`, puis fiche finale du lot 3.

## Raison

Lot 3 de l'ADR 0008 ; travail interrompu en fin de journée pour être poussé et repris sur un autre poste.

## Vérification

**Non vérifié** (pas de passage de `verificateur`). La CI GitHub peut échouer sur cette branche tant que le lot n'est pas fini.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise ».

## Message de commit proposé

```
wip: mouvements de stock et alerte de stock faible (ADR 0008, lot 3, non vérifié)
```
