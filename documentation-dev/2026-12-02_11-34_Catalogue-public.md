# Catalogue public (étape 6)

- **Date** : 2026-12-02 11:34
- **Branche** : feature/07-catalogue

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, mise à jour de `PLAN.md` et `.claude/MEMORY.md`, rédaction de la fiche |
| dev-symfony | sonnet | layout, liste filtrable et paginée, fiche produit par UUID, filtre `price`, miniatures Liip ; vérifications HTTP et lints OK |
| verificateur | haiku | lints container / Twig / YAML OK, PHPUnit sans test, contrôles HTTP conformes : verdict OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `src/Controller/CatalogueController.php` — créé
- `src/Dto/ProductListQuery.php` — créé
- `src/Twig/MoneyExtension.php` — créé
- `src/Repository/ProductRepository.php` — modifié
- `config/packages/liip_imagine.yaml` — modifié
- `templates/base.html.twig` — modifié
- `templates/_partials/product_image.html.twig` — créé
- `templates/catalogue/index.html.twig` — créé
- `templates/catalogue/show.html.twig` — créé
- `assets/app.js` — modifié
- `assets/styles/app.css` — modifié
- `public/images/no-image.svg` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_11-34_Catalogue-public.md` — créé

## Résumé des changements

- Layout `base.html.twig` : `lang="fr"`, viewport, en-tête avec navigation, pied de page et messages flash. Le bloc FrankenPHP qui chargeait des scripts depuis jsdelivr est retiré. Le CSS responsive passe par AssetMapper.
- Routes `/` (`app_home`) et `/catalogue` (`app_catalogue`) sur la même action. Le filtre par catégorie et la pagination (9 par page) passent par `#[MapQueryString]` et le DTO `readonly` `ProductListQuery`. La requête est `ProductRepository::findCatalogue()` (QueryBuilder + Paginator Doctrine).
- Fiche `/produit/{id}` : `Requirement::UUID` et `#[MapEntity]`, avec image, description, prix et stock. Un emplacement vide est réservé au bouton panier de l'étape 8.
- Filtre Twig `|price` (`MoneyExtension`) : formatage depuis les centimes avec `intdiv` et `%`, sans float.
- Liip : filtres `product_thumb` (400x300) et `product_detail` (900x675), loader sur `public/`. Image de repli `public/images/no-image.svg`.
- `PLAN.md` : cases de l'étape 6 cochées.

## Raison

Livrer le catalogue public prévu à l'étape 6 de `PLAN.md`.

## Vérification

Verdict de `verificateur` : **OK**.
- `lint:container`, `lint:twig` et `lint:yaml` passent.
- PHPUnit : aucun test exécuté.
- HTTP : `/`, `/catalogue`, `?category=violin` et une fiche existante répondent 200 ; un UUID inexistant répond 404.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » et « Points ouverts » mis à jour.

## Message de commit proposé

```
feat: ajouter le catalogue public (liste, fiche produit, miniatures Liip)
```
