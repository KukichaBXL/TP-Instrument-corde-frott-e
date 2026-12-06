# Refonte « maison de luxe » : L'Âme & l'Archet

- **Date** : 2026-12-04 16:36
- **Branche** : feature/14-Design

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Recueil des choix utilisateur (photos libres, contenu partout, nom « L'Âme & l'Archet », Cormorant Garamond, contact en vrai formulaire, Bruxelles, admin en français), orchestration, suppression de `violon-3.jpg` et de son crédit, rédaction de la fiche |
| architecte | opus | ADR 0006 (champs `Product`, `findFeatured`, routes éditoriales, contact, thème EasyAdmin, organisation CSS, catalogue fictif, lots) ; décisions dans `MEMORY.md` |
| general-purpose | sonnet | 27 photos Wikimedia Commons (CC0, domaine public, CC BY-SA), redimensionnées sans EXIF, `CREDITS.md` + `credits.json` ; police Cormorant Garamond (14 woff2 + OFL) |
| dev-symfony (lot 1) | sonnet | 9 champs `Product`, `findFeatured()`, paramètres de marque, global Twig `brand_name` |
| migrations (lot 2) | sonnet | Migration `Version20261204151504` (table `product` seule), appliquée sur `app` et `app_test`, schéma valide |
| dev-symfony (lot 3) | sonnet | EasyAdmin : thème bordeaux / or, `Font::System`, fiche technique, `fonts.css`, `admin.css`, favicon, `default_locale: fr` |
| dev-symfony (lot 5) | sonnet | `/contact` (CSRF, pot de miel, limiteur 3 / 15 min, destinataire fixe, `Reply-To`), coordonnées fictives `app.maison`, 12 tests |
| dev-symfony (lot 4) | sonnet | Site public : accueil, pages La Maison / Services / Crédits, en-tête et pied de page, fiche produit, habillage panier / commande / paiement / authentification / emails, Liip 4:5 `inset` |
| testeur (lot 6) | sonnet | Catalogue fictif de 15 pièces avec photo propre, tests adaptés et ajoutés (293 tests), base de démo rechargée, cache Liip vidé |
| verificateur | haiku | Verdict OK |

**Échecs et reprises** : aucun échec d'agent. Le lot 4 a d'abord cassé 6 tests de paiement (`app.flashes` lu deux fois), corrigé par l'agent lui-même.

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié
- `assets/app.js` — modifié
- `assets/styles/app.css` — modifié
- `config/packages/liip_imagine.yaml` — modifié
- `config/packages/translation.yaml` — modifié
- `config/packages/twig.yaml` — modifié
- `config/services.yaml` — modifié
- `src/Controller/Admin/DashboardController.php` — modifié
- `src/Controller/Admin/ProductCrudController.php` — modifié
- `src/Controller/CatalogueController.php` — modifié
- `src/Entity/Product.php` — modifié
- `src/Factory/ProductFactory.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Story/AppStory.php` — modifié
- `templates/_partials/product_image.html.twig` — modifié
- `templates/base.html.twig` — modifié
- `templates/cart/index.html.twig` — modifié
- `templates/catalogue/index.html.twig` — modifié
- `templates/catalogue/show.html.twig` — modifié
- `templates/checkout/index.html.twig` — modifié
- `templates/emails/order_confirmation.html.twig` — modifié
- `templates/emails/order_confirmation.txt.twig` — modifié
- `templates/order/index.html.twig` — modifié
- `templates/order/show.html.twig` — modifié
- `templates/payment/fake.html.twig` — modifié
- `templates/registration/register.html.twig` — modifié
- `templates/security/login.html.twig` — modifié
- `tests/Controller/Admin/AdminAccesTest.php` — modifié
- `tests/Controller/Admin/AdminProduitTest.php` — modifié
- `tests/Controller/CatalogueControllerTest.php` — modifié
- `tests/Controller/FakePaymentControllerTest.php` — modifié
- `tests/Entity/ProductTest.php` — modifié
- `tests/Fixtures/AppStoryTest.php` — modifié
- `tests/Mailer/OrderConfirmationMailerTest.php` — modifié
- `assets/fonts/cormorant-garamond/OFL.txt` — créé
- `assets/fonts/cormorant-garamond/cormorant-garamond-latin-300-normal.woff2` — créé
- `assets/fonts/cormorant-garamond/cormorant-garamond-latin-400-italic.woff2` — créé
- `assets/fonts/cormorant-garamond/cormorant-garamond-latin-400-normal.woff2` — créé
- `assets/fonts/cormorant-garamond/cormorant-garamond-latin-500-italic.woff2` — créé
- `assets/fonts/cormorant-garamond/cormorant-garamond-latin-500-normal.woff2` — créé
- `assets/fonts/cormorant-garamond/cormorant-garamond-latin-600-normal.woff2` — créé
- `assets/fonts/cormorant-garamond/cormorant-garamond-latin-700-normal.woff2` — créé
- `assets/fonts/cormorant-garamond/cormorant-garamond-latin-ext-300-normal.woff2` — créé
- `assets/fonts/cormorant-garamond/cormorant-garamond-latin-ext-400-italic.woff2` — créé
- `assets/fonts/cormorant-garamond/cormorant-garamond-latin-ext-400-normal.woff2` — créé
- `assets/fonts/cormorant-garamond/cormorant-garamond-latin-ext-500-italic.woff2` — créé
- `assets/fonts/cormorant-garamond/cormorant-garamond-latin-ext-500-normal.woff2` — créé
- `assets/fonts/cormorant-garamond/cormorant-garamond-latin-ext-600-normal.woff2` — créé
- `assets/fonts/cormorant-garamond/cormorant-garamond-latin-ext-700-normal.woff2` — créé
- `assets/images/CREDITS.md` — créé
- `assets/images/atelier-detail.jpg` — créé
- `assets/images/atelier-luthier.jpg` — créé
- `assets/images/credits.json` — créé
- `assets/images/favicon.svg` — créé
- `assets/images/hero-salle-concert.jpg` — créé
- `assets/images/hero-violon.jpg` — créé
- `assets/images/maison.jpg` — créé
- `assets/images/univers-accessoire.jpg` — créé
- `assets/images/univers-alto.jpg` — créé
- `assets/images/univers-archet.jpg` — créé
- `assets/images/univers-contrebasse.jpg` — créé
- `assets/images/univers-violon.jpg` — créé
- `assets/images/univers-violoncelle.jpg` — créé
- `assets/styles/admin.css` — créé
- `assets/styles/fonts.css` — créé
- `assets/styles/pages.css` — créé
- `config/packages/rate_limiter.yaml` — créé
- `docs/architecture/decisions/0006-maison-de-luxe-contenu-editorial.md` — créé
- `fixtures/images/accessoire-colophane.jpg` — créé
- `fixtures/images/accessoire-cordes.jpg` — créé
- `fixtures/images/accessoire-etui.jpg` — créé
- `fixtures/images/accessoire-sourdine.jpg` — créé
- `fixtures/images/alto-1.jpg` — créé
- `fixtures/images/alto-2.jpg` — créé
- `fixtures/images/archet-1.jpg` — créé
- `fixtures/images/archet-2.jpg` — créé
- `fixtures/images/archet-3.jpg` — créé
- `fixtures/images/contrebasse-1.jpg` — créé
- `fixtures/images/violon-1.jpg` — créé
- `fixtures/images/violon-2.jpg` — créé
- `fixtures/images/violon-4.jpg` — créé
- `fixtures/images/violoncelle-1.jpg` — créé
- `fixtures/images/violoncelle-2.jpg` — créé
- `migrations/Version20261204151504.php` — créé
- `src/Content/PhotoCredit.php` — créé
- `src/Content/PhotoCredits.php` — créé
- `src/Controller/ContactController.php` — créé
- `src/Controller/HomeController.php` — créé
- `src/Controller/PageController.php` — créé
- `src/Dto/ContactMessage.php` — créé
- `src/Form/ContactFormType.php` — créé
- `src/Mailer/ContactMailer.php` — créé
- `templates/_partials/product_card.html.twig` — créé
- `templates/_partials/reassurance.html.twig` — créé
- `templates/contact/index.html.twig` — créé
- `templates/emails/contact.html.twig` — créé
- `templates/emails/contact.txt.twig` — créé
- `templates/home/_temoignages.html.twig` — créé
- `templates/home/index.html.twig` — créé
- `templates/pages/credits.html.twig` — créé
- `templates/pages/maison.html.twig` — créé
- `templates/pages/services.html.twig` — créé
- `tests/Architecture/AucuneRessourceExterneTest.php` — créé
- `tests/Content/PhotoCreditsTest.php` — créé
- `tests/Controller/ContactControllerTest.php` — créé
- `tests/Controller/HomeControllerTest.php` — créé
- `tests/Controller/PageControllerTest.php` — créé
- `tests/Dto/ContactMessageTest.php` — créé
- `tests/Mailer/ContactMailerTest.php` — créé
- `tests/Repository/ProductRepositoryTest.php` — créé
- `fixtures/images/violon-3.jpg` — supprimé (téléchargée pendant la tâche, jamais versionnée)
- `documentation-dev/2026-12-04_16-36_Maison-de-luxe-Ame-et-Archet.md` — créé

## Résumé des changements

- Nom de la maison « L'Âme & l'Archet » centralisé (`app.brand_name`), expéditeur des emails, titre du back-office ; coordonnées fictives à Bruxelles (`app.maison`, global Twig `maison`).
- `Product` : fiche technique (`maker`, `size`, `yearMade`, `origin`, `woods`, `provenance`, `hasCertificate`, `includedServices`) et `featured` ; non recopiés dans `OrderItem` ; migration non destructive.
- Accueil (`HomeController`) : bandeau La Fenice, réassurance, sélection d'exception (`findFeatured(4)`), mosaïque des 6 univers, atelier, témoignages statiques, bandeau final. `/` ne liste plus le catalogue.
- Pages `/la-maison`, `/services`, `/credits-photographiques` (lues depuis `credits.json`, attribution CC BY-SA), `/contact`.
- Thème : `fonts.css` (Cormorant Garamond auto-hébergée), `app.css` réécrit, `pages.css` ; cadre « vitrine » 4:5 pour les photos produits ; aucune ressource externe (test d'architecture).
- Back-office EasyAdmin en français, thème bordeaux et or, blocs « Fiche technique » et « Mise en avant ».
- Catalogue de démo : 15 pièces fictives (luthiers et ateliers inventés), une photo par produit.

## Raison

Demande utilisateur : site « beaucoup plus classe », de luxe, avec plus de contenu et des images parlantes, cohérent jusqu'au panier et au back-office.

## Vérification

Verdict de `verificateur` : **OK** — PHPUnit 293 tests / 1305 assertions, `lint:container`, `lint:twig` (27), `lint:yaml` (34), `doctrine:schema:validate` dev et test, `debug:asset-map`, PHPStan sans erreur, PHP-CS-Fixer 0 fichier, HTTP 200 sur les 9 pages publiques. Rendu visuel non contrôlé dans un navigateur.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, Décisions (ADR 0006, par `architecte`), Points ouverts (design, photos).

## Message de commit proposé

```
feat: refonte « maison de luxe » L'Âme & l'Archet (fiche technique produit, pages éditoriales, contact, thème, catalogue fictif, admin en français)
```
