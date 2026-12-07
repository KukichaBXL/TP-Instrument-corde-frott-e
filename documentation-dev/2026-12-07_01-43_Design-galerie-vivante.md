# Design « Galerie vivante » (client + back-office), archets recomposés, badges sobres, ADR 0007 et 0008

- **Date** : 2026-12-07 01:43
- **Branche** : feature/14-Design

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Choix de direction avec l'utilisateur (« Galerie vivante », mouvement « élégant et présent »), briefs, consigne de badges sobres transmise en cours de mission, rédaction de la fiche, mémoire |
| dev-symfony | sonnet | Vues client : `symfony/ux-icons` (Tabler local), contrôleurs Stimulus `header` / `reveal` / `toast` / `pop`, View Transitions et morphing carte → fiche, badges produit, frise de commande, formulaires, paiement factice ; 330 tests OK |
| dev-symfony | sonnet | EasyAdmin : `useCustomIconSet('tabler')`, vrai tableau de bord (`DashboardStats`), badges de statut / catégorie / stock / rôle sobres, mouvement CSS ; 334 tests OK |
| architecte | opus | ADR 0007 (espace client, adresses, réinitialisation) et 0008 (stock, expédition, exports, contact), 6 lots ; 16 choix validés par l'utilisateur (« tout valider ») |
| session principale | opus (claude-opus-5-5) | Photos d'archets recomposées (détourage, fond uniforme, diagonale, 4:5) et suppression du cas spécial `photo--entiere` ; tons de statut client dérivés de la palette (`.badge--st-<statut>`, `--ok` encre) ; 3 icônes inutilisées supprimées ; ADR passées en « accepté » |
| verificateur | haiku | OK : 333 tests, 1452 assertions ; lint conteneur / Twig / YAML ; PHPStan ; CS ; asset map ; icônes toutes présentes ; fixtures et cache Liip rechargés |

**Échecs et reprises** : mission admin — `Actions::update()` sur des actions natives non déclarées → 500, retiré (icônes `internal:*` d'EasyAdmin conservées) ; un test d'authentification attendait encore la redirection du tableau de bord, adapté. Archets : première recomposition avec un rectangle de fond visible, refaite avec fond uniformisé.

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `config/bundles.php` — modifié
- `config/reference.php` — modifié
- `config/packages/ux_icons.yaml` — créé
- `assets/icons/symfony.svg` — créé
- `assets/icons/tabler/` — créé (73 SVG Tabler importés par `ux:icons:import`, un fichier par icône)
- `assets/controllers/header_controller.js` — créé
- `assets/controllers/reveal_controller.js` — créé
- `assets/controllers/toast_controller.js` — créé
- `assets/controllers/pop_controller.js` — créé
- `assets/controllers/theme_controller.js` — modifié
- `assets/styles/app.css` — modifié
- `assets/styles/pages.css` — modifié
- `assets/styles/admin.css` — modifié
- `assets/images/credits.json` — modifié
- `assets/images/CREDITS.md` — modifié
- `fixtures/images/met-504517-archet.jpg` — modifié
- `fixtures/images/met-504518-archet.jpg` — modifié
- `fixtures/images/met-503154-archet.jpg` — modifié
- `src/Enum/InstrumentCategory.php` — modifié
- `src/Enum/OrderStatus.php` — modifié
- `src/Twig/ProductBadgeExtension.php` — créé
- `src/Service/Admin/DashboardStats.php` — créé
- `src/Repository/OrderRepository.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Controller/Admin/DashboardController.php` — modifié
- `src/Controller/Admin/OrderCrudController.php` — modifié
- `src/Controller/Admin/ProductCrudController.php` — modifié
- `src/Controller/Admin/UserCrudController.php` — modifié
- `templates/base.html.twig` — modifié
- `templates/_partials/flash.html.twig` — créé
- `templates/_partials/form_field.html.twig` — créé
- `templates/_partials/order_timeline.html.twig` — créé
- `templates/_partials/product_badges.html.twig` — créé
- `templates/_partials/status_badge.html.twig` — créé
- `templates/_partials/product_card.html.twig` — modifié
- `templates/_partials/product_image.html.twig` — modifié
- `templates/_partials/reassurance.html.twig` — modifié
- `templates/catalogue/index.html.twig` — modifié
- `templates/catalogue/show.html.twig` — modifié
- `templates/checkout/index.html.twig` — modifié
- `templates/components/AddToCartButtonComponent.html.twig` — modifié
- `templates/components/CartCounterComponent.html.twig` — modifié
- `templates/components/CartLiveComponent.html.twig` — modifié
- `templates/contact/index.html.twig` — modifié
- `templates/home/index.html.twig` — modifié
- `templates/home/_temoignages.html.twig` — modifié
- `templates/order/index.html.twig` — modifié
- `templates/order/show.html.twig` — modifié
- `templates/pages/credits.html.twig` — modifié
- `templates/pages/maison.html.twig` — modifié
- `templates/pages/services.html.twig` — modifié
- `templates/payment/fake.html.twig` — modifié
- `templates/registration/register.html.twig` — modifié
- `templates/security/login.html.twig` — modifié
- `templates/admin/dashboard.html.twig` — créé
- `templates/admin/_status_badge.html.twig` — créé
- `templates/admin/field/status.html.twig` — créé
- `templates/admin/field/category.html.twig` — créé
- `templates/admin/field/stock.html.twig` — créé
- `templates/admin/field/roles.html.twig` — créé
- `tests/Enum/IconesEnumTest.php` — créé
- `tests/Twig/ProductBadgeExtensionTest.php` — créé
- `tests/Service/Admin/DashboardStatsTest.php` — créé
- `tests/Controller/Admin/AdminAccesTest.php` — modifié
- `tests/Controller/AuthentificationTest.php` — modifié
- `tests/Controller/CatalogueControllerTest.php` — modifié
- `docs/architecture/decisions/0007-espace-client-adresses-reinitialisation.md` — créé
- `docs/architecture/decisions/0008-back-office-stock-expedition-exports-contact.md` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-07_01-43_Design-galerie-vivante.md` — créé

## Résumé des changements

- **Icônes** : `symfony/ux-icons`, jeu Tabler enregistré localement (aucun appel réseau), icône par catégorie et par statut ; EasyAdmin bascule de FontAwesome à Tabler.
- **Mouvement** (coupé sous `prefers-reduced-motion`) : transitions de page et morphing carte → fiche, apparitions au défilement, en-tête translucide, zoom et élévation des cartes, toasts, « pop » du compteur panier ; côté admin, cascade de tuiles en CSS pur.
- **Client** : badges produit (Vendu, Pièce unique, Certificat, Sélection), filtres en pastilles, fiche technique à icônes, bloc d'achat collant, panier à boutons-icônes, frise d'étapes de commande, passerelle de paiement factice mise en scène, formulaires à icônes.
- **Back-office** : vrai tableau de bord (à expédier, en attente, CA encaissé, ruptures, dernières commandes, accessoires à réapprovisionner), badges de statut / catégorie / stock / rôle.
- **Badges sobres** à la demande de l'utilisateur : plus de vert / orange / rouge ; différenciation par trait, icône et libellé, bordeaux réservé à l'icône « payée » (à expédier) et à « Rupture ».
- **Archets** : photos recomposées en diagonale au format 4:5 sur fond uni (crédits mis à jour).
- **Conception** des fonctionnalités à venir : ADR 0007 et 0008 acceptées, 6 lots.

## Raison

L'utilisateur jugeait le design trop simple (« manque de picto… de mouvement et de 2026 »), les archets mal rendus dans les cartes et les couleurs des badges hors thème ; il demande aussi un espace client et un back-office « plus fournis » (conçus ici, implémentés dans les lots suivants).

## Vérification

`verificateur` : OK (333 tests, 1452 assertions, lint, PHPStan, PHP-CS-Fixer, asset map, icônes, HTTP 200). Rendu à contrôler à l'œil (aucun navigateur utilisé) : morphing, menu mobile, toasts, contrastes des badges sobres en sombre, tableau de bord admin.

## Mémoire

`.claude/MEMORY.md` : Décisions (ADR 0007 / 0008 acceptées et choix utilisateur, Design « Galerie vivante »).

## Message de commit proposé

```
feat: design « galerie vivante » (icônes Tabler, mouvement, badges sobres, tableau de bord admin) et ADR 0007-0008
```
