# Back-office EasyAdmin (étape 11)

- **Date** : 2026-12-03 12:46
- **Branche** : feature/12-BackOffiche-EasyAdmin

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, arbitrage M2 avec l'utilisateur, correctif M2 (stock désactivé en édition) et son test, rédaction de la fiche, mise à jour de `MEMORY.md` et `PLAN.md` |
| architecte | opus | Conception de l'étape, ADR 0005, 3 lignes de « Décisions » dans `MEMORY.md` |
| admin-crud | haiku | Dashboard, CRUD `Product` / `User` / `Order` (lecture seule), template des lignes de commande |
| dev-symfony | sonnet | Vich sans suppression de fichiers, `AdminOrderTransitioner`, `ProductRepository::lockByIds()`, correctifs B1/B2/B3 de l'audit étape 10 ; 110 tests OK |
| dev-symfony | sonnet | `OrderTransitionController` (POST + CSRF) et actions Expédier / Annuler / Rembourser sur le détail commande |
| testeur | sonnet | Tests du back-office, des transitions et des correctifs B1/B2/B3 ; 14 échecs dus à 2 bugs de production signalés |
| auditeur-securite | opus | Audit : 0 critique, 0 haute, 2 moyennes (M1 recherche sur `User.password`, M2 stock écrasé par l'édition), 6 basses |
| dev-symfony | sonnet | Correction des bugs 1 (`MenuItem::linkToCrud` inexistant → `linkTo`) et 2 (statut enum en `TextField` → `ChoiceField`), M1 (`setSearchFields`) ; 153 tests OK |
| verificateur | haiku | OK (153 tests, lints OK) |
| verificateur | haiku | OK après correctif M2 (154 tests, 501 assertions, lints OK) |

**Échecs et reprises** : `testeur` a révélé deux bugs bloquant toutes les pages EasyAdmin (500) ; renvoi à `dev-symfony`, corrigés. Une tentative de `testeur` de modifier temporairement le code de production a été refusée par les permissions, sans contournement.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0005-back-office.md` — créé
- `config/packages/vich_uploader.yaml` — modifié
- `src/Controller/Admin/DashboardController.php` — créé
- `src/Controller/Admin/ProductCrudController.php` — créé
- `src/Controller/Admin/UserCrudController.php` — créé
- `src/Controller/Admin/OrderCrudController.php` — créé
- `src/Controller/Admin/OrderTransitionController.php` — créé
- `src/Service/AdminOrderTransitioner.php` — créé
- `src/Repository/ProductRepository.php` — modifié
- `src/Payment/PaymentResultHandler.php` — modifié
- `src/Mailer/OrderConfirmationMailer.php` — modifié
- `templates/admin/order/items.html.twig` — créé
- `tests/Support/AdminTestTrait.php` — créé
- `tests/Controller/Admin/AdminAccesTest.php` — créé
- `tests/Controller/Admin/AdminProduitTest.php` — créé
- `tests/Controller/Admin/AdminUtilisateurTest.php` — créé
- `tests/Controller/Admin/AdminCommandeTest.php` — créé
- `tests/Service/AdminOrderTransitionerTest.php` — créé
- `tests/Payment/PaymentResultHandlerProduitSupprimeTest.php` — créé
- `tests/Mailer/OrderConfirmationMailerTest.php` — modifié
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié

## Résumé des changements

- Back-office `/admin` réservé à `ROLE_ADMIN` (`#[IsGranted]` sur le dashboard et chaque CRUD, `access_control` existant) ; anonyme → `/connexion`, `ROLE_USER` → 403.
- `Product` : CRUD complet, prix en centimes entiers, upload Vich sans case « supprimer », recherche sur `name` ; stock saisi à la création, désactivé en édition (M2).
- `User` : liste, détail, édition du seul rôle `ROLE_ADMIN` (désactivé sur sa propre fiche) ; ni création, ni suppression, ni mot de passe ; recherche sur `email` (M1).
- `Order` : lecture seule avec lignes de commande (snapshot) ; actions Expédier / Annuler / Rembourser (`ship`, `cancel`, `refund`) affichées seulement si possibles, en POST avec jeton CSRF lié à la commande et à la transition, via `AdminOrderTransitioner` (liste blanche, transaction, verrou). `pay` et `checkout` jamais exposés.
- Vich ne supprime plus les anciennes images (snapshots `OrderItem.productImage` préservés).
- Audit étape 10 : B2 (produit supprimé pendant le paiement → `OutOfStock` via `lockByIds()`), B1 (toute erreur d'email rattrapée après commit), B3 (log sans message ni adresse).
- 44 tests ajoutés (154 au total).

## Raison

Étape 11 de `PLAN.md` (back-office EasyAdmin), conformément à l'ADR 0005, avec les points de `MEMORY.md` rattachés à cette étape (ne jamais exposer `pay`, audit B1/B2/B3, snapshot des images) et les constats M1/M2 de l'audit de l'étape.

## Vérification

`verificateur` : **OK** — 154 tests, 501 assertions ; `lint:container`, `lint:twig`, `lint:yaml` OK ; `strict_types` présent partout.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Décisions » (ADR 0005 par `architecte`, recherche et stock par la session principale), « Points ouverts » (B1/B2/B3 de l'étape 10 résolus, constats bas de l'audit étape 11 ajoutés).

## Message de commit proposé

```
feat: back-office EasyAdmin (produits, utilisateurs, commandes et transitions)
```
