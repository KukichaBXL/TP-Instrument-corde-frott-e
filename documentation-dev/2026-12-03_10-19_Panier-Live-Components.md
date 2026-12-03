# Panier en session avec Live Components (étape 8)

- **Date** : 2026-12-03 10:19
- **Branche** : feature/09-Panier

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, rédaction de la fiche, mise à jour de `MEMORY.md` et `PLAN.md` |
| architecte | opus | ADR 0002 (API de `CartService`, règles de quantité / stock, composants, tests) + décisions dans `MEMORY.md` |
| dev-symfony | sonnet | Implémentation conforme à l'ADR, sans écart de conception ; ajout réel au panier vérifié par une requête Live |
| testeur | sonnet | `CartServiceTest` : 18 tests, 51 assertions, OK. Tests avec base non écrits : base `app_test` non créable par l'utilisateur `app` |
| verificateur | haiku | OK : PHPUnit, lints, 3 composants Live, aucun `fetch()` ni `float`, pages 200 |

**Échecs et reprises** : aucun. Pour contourner un `APP_SECRET` vide qui provoquait des erreurs 500, `dev-symfony` a créé un fichier local `.env.dev.local`, non versionné (voir Points ouverts).

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0002-panier.md` — créé
- `src/Service/CartService.php` — créé
- `src/Dto/Cart.php` — créé
- `src/Dto/CartLine.php` — créé
- `src/Repository/ProductRepository.php` — modifié
- `src/Twig/Components/AddToCartButtonComponent.php` — créé
- `src/Twig/Components/CartLiveComponent.php` — créé
- `src/Twig/Components/CartCounterComponent.php` — créé
- `templates/components/AddToCartButtonComponent.html.twig` — créé
- `templates/components/CartLiveComponent.html.twig` — créé
- `templates/components/CartCounterComponent.html.twig` — créé
- `src/Controller/CartController.php` — créé
- `templates/cart/index.html.twig` — créé
- `templates/catalogue/show.html.twig` — modifié
- `templates/base.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `tests/Service/CartServiceTest.php` — créé
- `documentation-dev/2026-12-03_10-19_Panier-Live-Components.md` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié

## Résumé des changements

- **Session** : `CartService` stocke uniquement `[uuid => quantité]` sous la clé `cart` de la session. Le panier est ouvert aux visiteurs anonymes et conservé à la connexion.
- **Règles** : quantité comprise entre 1 et `min(stock, 10)`, cumul quand on ajoute un produit déjà présent. Un produit en rupture, un produit supprimé ou un UUID invalide est retiré du panier et signalé par `adjusted`. Les montants restent en centimes (`int`).
- **Pas de N+1** : les produits du panier sont chargés en une seule requête (`ProductRepository::findIndexedByIds`).
- **Composants Live** :
  - `AddToCartButtonComponent` sur la fiche produit ;
  - `CartLiveComponent` sur `/panier` (boutons −, +, retirer, vider ; sous-total en direct) ;
  - `CartCounterComponent` dans l'en-tête, mis à jour par l'événement `cart:updated`.
  - Aucun `fetch()` ni JavaScript écrit à la main ; aucun prix modifiable côté client.
- **Tests** : premiers tests unitaires du projet (`CartServiceTest`).

## Raison

Étape 8 de `PLAN.md` et module « Panier » du cahier des charges : Live Components uniquement, sous-total en direct, tests sur le panier.

## Vérification

`verificateur` : **OK**. PHPUnit : 18 tests, 51 assertions. `lint:container`, `lint:twig` et `lint:yaml` passent. Les 3 composants Live sont enregistrés. `/`, `/catalogue`, `/panier` et la fiche produit répondent 200.

## Mémoire

`.claude/MEMORY.md` mis à jour :
- Décisions : 3 lignes ajoutées par `architecte` (ADR 0002).
- Point de reprise.
- Points ouverts : `APP_SECRET` et base de test ; le point sur la fusion des quantités `OrderItem` est désormais réglé par le panier.

Étape 8 cochée dans `PLAN.md`.

## Message de commit proposé

```
feat: panier en session avec composants Live (ajout, quantités, compteur) et tests de CartService
```
