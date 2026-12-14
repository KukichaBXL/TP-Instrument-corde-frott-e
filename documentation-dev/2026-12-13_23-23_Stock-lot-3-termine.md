# Mouvements de stock (ADR 0008, lot 3) — fin du lot : contrôles, tests, vérification

- **Date** : 2026-12-13 23:23
- **Branche** : feature/17-BackOffice-Stock

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, rédaction de la fiche, mise à jour de `.claude/MEMORY.md` |
| migrations | sonnet | relecture de `Version20261211123504` (non modifiée) ; down/up OK ; `doctrine:schema:validate` OK ; fixtures rechargées : 15 produits, 0 écart stock ↔ somme des mouvements (15 `initial`, 6 `sale`) ; `admin@admin.com` intact ; PHPUnit 549 tests OK |
| testeur | sonnet | 9 fichiers de tests créés (70 tests) ; aucun bug applicatif découvert ; suite complète 619 tests OK, PHPStan et CS-Fixer OK |
| verificateur | haiku | **OK** : lint container / Twig / YAML, PHPStan niveau 6 (0 erreur), CS-Fixer (0 fichier), PHPUnit 619 tests / 2631 assertions |

**Échecs et reprises** : aucun côté agents (les échecs internes de `testeur` portaient sur ses propres tests : API Foundry 2 sans `->object()`, produit non persisté, unicité de l'email admin, sélecteur `#main`).

## Fichier(s) modifié(s)

- `tests/Architecture/StockModifieSeulementParStockManagerTest.php` — créé
- `tests/Entity/StockMovementTest.php` — créé
- `tests/Entity/ProductSeuilEtBornesTest.php` — créé
- `tests/Dto/StockAdjustmentTest.php` — créé
- `tests/Service/Stock/StockManagerTest.php` — créé
- `tests/Doctrine/ProductInitialStockListenerTest.php` — créé
- `tests/EventSubscriber/OrderPaidSubscriberMouvementsTest.php` — créé
- `tests/Controller/Admin/AdminStockTest.php` — créé
- `tests/Fixtures/AppStoryStockTest.php` — créé
- `documentation-dev/2026-12-13_23-23_Stock-lot-3-termine.md` — créé
- `.claude/MEMORY.md` — modifié

Le code applicatif et la migration du lot 3 étaient déjà dans le commit `43c8012` (wip, présent sur `main`) ; voir `documentation-dev/2026-12-11_13-56_Stock-lot-3-en-cours.md`.

## Résumé des changements

- Contrôles de la migration du lot 3 (réversibilité, synchronisation schéma, cohérence des données de démo) : tous verts, aucune correction.
- Couverture de test du lot 3 : règle d'architecture (stock modifié seulement par `StockManager`), `StockMovement`, `StockManager` (`recordInitial`, `recordSale`, `restockOrder`, `adjust` et ses refus), listener de stock initial, DTO `StockAdjustment`, mouvements `sale` au paiement, écrans admin (ajustement, CSRF, droits, journal en lecture seule, détail produit, filtre et tableau de bord « Stock faible »), bornes et seuil, cohérence de `AppStory`.

## Raison

Terminer le lot 3 de l'ADR 0008, interrompu le 2026-12-11 avant ses contrôles et ses tests.

## Vérification

`verificateur` : **OK** (619 tests, 2631 assertions, lints, PHPStan, CS-Fixer).

Points ouverts relevés : CSRF sans état de l'ajustement testé côté serveur seulement ; `restockOrder` sans écran avant le lot 4 ; concurrence réelle à deux processus non testée ; test d'architecture textuel (`setStock` public reste utilisé par Foundry et le formulaire de création via PropertyAccessor) ; `tests/Entity/OrderTest.php:73` appelle `setStatus()` (test d'entité, la règle d'architecture ne couvre que `src/`).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Points ouverts » (compteur de tests).

## Message de commit proposé

```
test: termine le lot 3 de l'ADR 0008 (contrôles migration, 70 tests stock, vérification OK)
```
