# 0006 — Maison de luxe « L'Âme & l'Archet » : identité, fiche technique, contenu éditorial

- Date : 2026-12-04
- Statut : accepté
- Étape : hors `PLAN.md` (refonte demandée par l'utilisateur avant l'étape 13, branche `feature/14-Design`) ; prolonge l'ADR 0001 (modèle), 0004 (emails) et 0005 (back-office) ; remplace la décision « Design » du 2026-12-04 sur l'organisation du CSS et les polices
- Exécution : `dev-symfony` → `migrations` → `dev-symfony` → `testeur` → `verificateur` (lots au §11) ; `auditeur-securite` recommandé sur le formulaire de contact

## Contexte

L'utilisateur veut un site **de luxe**, plus riche en contenu sans surcharge, avec des photographies. Décisions déjà prises par lui :

- nom de la maison : **« L'Âme & l'Archet »**, à la place de « Cordes frottées » partout (titre, logo, emails, expéditeur, EasyAdmin) ;
- police **Cormorant Garamond** (OFL) auto-hébergée dans `assets/fonts/` (woff2 et licence, téléchargées par un autre agent) ; l'interface garde une sans-serif système ;
- **photos libres** (Wikimedia Commons) dans `fixtures/images/` (au moins une par produit du catalogue de démo) et `assets/images/` (bandeau, atelier, salle de concert, univers par catégorie), crédits dans `assets/images/CREDITS.md` ; CC BY / CC BY-SA imposent une **attribution visible** → page « Crédits photographiques » liée depuis le pied de page ;
- contenu : accueil complet (bandeau, sélection d'exception, univers par catégorie, savoir-faire, témoignages, réassurance), fiche produit enrichie (fiche technique, **champs en base**), pages La Maison / Services / Contact, pied de page en colonnes ; panier, commande, paiement, authentification et EasyAdmin cohérents ;
- catalogue de démo **fictif** : aucune marque ni personne réelle (aujourd'hui Yamaha, Eastman, Stentor, Pirastro, Dominant, Gewa, « façon Stradivarius »), 6 catégories conservées, prix cohérents en centimes.

Constats sur le code (vérifiés dans `vendor/`) :

- **AssetMapper 7.4.24, `CssAssetUrlCompiler`** : réécrit les `url(...)` relatives **et** les `@import "..."` relatifs des CSS vers le chemin public versionné (la mention « AssetMapper ne réécrit pas les `@import` » de la décision Design est inexacte pour cette version). `missing_import_mode: strict` en dev / test : une `url()` vers un fichier absent lève une exception à la compilation du CSS (donc une page en erreur), en `warn` en prod.
- **ImportMap** : chaque CSS importé par `assets/app.js` est rendu par `importmap('app')` en `<link rel="stylesheet">` distinct (pas de cascade de téléchargements comme avec `@import`).
- **EasyAdmin 5.10.4** : `Dashboard::setTheme(Theme)` (couleur primaire distincte clair / sombre, gamme de gris dont `taupe` / `stone`, rayon, police) ; `Theme::font()` avec une **chaîne** charge la police depuis **Bunny Fonts** (CDN externe, interdit ici) ; `Font::System` ou une police embarquée sont servies localement ; `Assets::addCssFile()` passe par `asset()`, donc par AssetMapper (chemin versionné, `url()` réécrites). `IntegerField::setNumberFormat()` existe. `FormField::addFieldset()` existe. `BooleanField` s'affiche par défaut en interrupteur modifiable depuis l'index.
- `/` et `/catalogue` servent aujourd'hui le même contenu (`CatalogueController::index`, double route) ; le bandeau `.hero` est conditionné dans `catalogue/index.html.twig`.
- `ProductFactory::defaults()` copie `fixtures/images/<catégorie>.jpg` (6 images générées) : ces 6 fichiers doivent **continuer d'exister** (repli et tests). `AppStory` référence les produits par **index** de `catalogue()` ; `AppStoryTest` par **nom**.
- Filtres Liip `product_thumb` (400×300) et `product_detail` (900×675), paysage, alors qu'un instrument est vertical. Le cache Liip est indexé par nom de fichier : une image remplacée sous le même nom reste servie depuis l'ancien cache.
- `symfony/rate-limiter` et `symfony/lock` déjà installés (limitation de connexion). Les formulaires utilisent le CSRF de `csrf.yaml` (comme l'inscription).
- Paramètre `app.mailer_from: 'Boutique cordes frottées <boutique@exemple.test>'`, vérifié par deux tests.

## Décision

### 1. Nom de la maison : une seule source

- `config/services.yaml` : `app.brand_name: "L'Âme & l'Archet"` ; `app.mailer_from: "%app.brand_name% <boutique@exemple.test>"` (adresse inchangée) ; `app.contact_to: 'maison@exemple.test'`.
- `config/packages/twig.yaml` : global `brand_name: '%app.brand_name%'`, utilisé par `base.html.twig` (titre `… | {{ brand_name }}`, logo), les emails et les pages.
- `DashboardController` reçoit `#[Autowire('%app.brand_name%')] private readonly string $brandName`.
- Apostrophe droite, exactement comme donnée par l'utilisateur (voir points à trancher). Twig échappe `&` et `'` ; les tests comparent le texte décodé (`text()` du crawler) ou `getFrom()[0]->getName()`.

### 2. `Product` : fiche technique (8 champs) et mise en avant (1 champ), soit 9 colonnes compatibles avec les lignes existantes

| Propriété | Colonne | Type Doctrine | Null | Défaut | Validation | Libellé |
|---|---|---|---|---|---|---|
| `maker` | `maker` | `string` 150 | oui | `NULL` | `Length(max: 150)` | Luthier / atelier |
| `size` | `instrument_size` | `string` 30 | oui | `NULL` | `Length(max: 30)` | Taille / format (« 4/4 », « 40,5 cm ») |
| `yearMade` | `year_made` | `smallint` unsigned | oui | `NULL` | `Range(min: 1550, max: 2100)` | Année |
| `origin` | `origin` | `string` 150 | oui | `NULL` | `Length(max: 150)` | Origine (ville, pays) |
| `woods` | `woods` | `string` 255 | oui | `NULL` | `Length(max: 255)` | Bois et matériaux |
| `provenance` | `provenance` | `text` | oui | `NULL` | `Length(max: 2000)` | Provenance / historique |
| `hasCertificate` | `has_certificate` | `boolean` | non | `0` | — | Certificat d'authenticité |
| `includedServices` | `included_services` | `text` | oui | `NULL` | `Length(max: 2000)` | Services inclus (un par ligne) |
| `featured` | `featured` | `boolean` | non | `0` | — | Sélection d'exception |

- Nom de colonne explicite `instrument_size` (évite toute ambiguïté avec un mot-clé SQL). Booléens : `#[ORM\Column(options: ['default' => false])] private bool $x = false;`. Aucun montant ajouté, aucun `float`.
- **Texte libre** pour `woods` et `origin`, pas d'enum : un instrument associe plusieurs bois par pièce (table, fond, éclisses, touche ; baguette et hausse pour un archet), les accessoires n'en ont pas, et l'origine est une ville + un pays sans liste fermée utile. Aucun filtre catalogue n'est prévu sur ces champs.
- Méthodes ajoutées : getters / setters classiques (setters typés nullable), `isFeatured()` / `setFeatured(bool)`, `hasCertificate()` / `setHasCertificate(bool)` ; `getIncludedServicesList(): list<string>` (découpe par lignes, `trim`, lignes vides retirées — logique dans l'entité, pas dans Twig) ; `hasTechnicalSheet(): bool` (au moins un champ de la fiche renseigné ou certificat).
- **Pas de recopie dans `OrderItem`.** Le snapshot (ADR 0001) conserve ce qui fait foi pour la commande : désignation, image, prix unitaire. La fiche technique est descriptive et le certificat est un document physique remis avec l'instrument. La recopier imposerait 7 colonnes et une migration sur `order_item` pour une information jamais affichée dans l'historique. Pour que l'identité de la pièce survive dans le snapshot, **le nom des produits porte l'auteur** (« Violon d'Ottavio Belcastri, Crémone 1926 ») : `productName` la conserve déjà.
- Migration : générée par `make:migration` (agent `migrations`), une seule, `ALTER TABLE product ADD ...` (colonnes nullables ou `DEFAULT 0 NOT NULL`), `down()` qui supprime les 9 colonnes ; aucune donnée à reprendre. Pas d'index sur `featured` (catalogue de quelques dizaines de lignes, faible cardinalité).

### 3. Sélection d'exception : champ `featured` éditorial

- Champ `featured` (§2), coché dans EasyAdmin : choix éditorial explicite, ce qu'attend une maison de luxe (un critère calculé — prix le plus élevé, nouveautés — ne laisse aucun contrôle et change à chaque vente).
- `ProductRepository::findFeatured(int $limit = 4): list<Product>` : `featured = true AND stock > 0`, `ORDER BY createdAt DESC, id DESC`, `setMaxResults($limit)`. Une requête, aucun calcul dans le contrôleur.
- Section masquée si la liste est vide (aucun repli automatique).

### 4. Accueil et routes

- `/` est désormais une **vraie page d'accueil** : `App\Controller\HomeController::index()` (`#[Route('/', name: 'app_home', methods: ['GET'])]`, nom de route conservé : redirections de connexion et de déconnexion inchangées). Il rend `home/index.html.twig` avec `featured` (`findFeatured(4)`) et `categories` (`InstrumentCategory::cases()`).
- `CatalogueController::index` ne garde que `/catalogue` (`app_catalogue`) ; la condition `.hero` de `catalogue/index.html.twig` disparaît (le point ouvert « `/` et `/catalogue` servent le même contenu » est clos).
- Sections de l'accueil, dans l'ordre : bandeau photo (`<img>` plein cadre avec `alt`, titre `h1` = nom de la maison, accroche, bouton « Découvrir la collection ») ; réassurance (4 engagements) ; sélection d'exception ; univers par catégorie (6 vignettes photo → `/catalogue?category=…`) ; savoir-faire (photo d'atelier, texte, lien La Maison) ; témoignages (3) ; bandeau final salle de concert + liens Services / Contact.
- Photos de décor en `<img>` (avec `alt`, `width`/`height`, `loading="lazy"` hors bandeau, `object-fit` en CSS) plutôt qu'en `background-image` : texte alternatif, aucun `style=` inline.

### 5. Pages éditoriales

- `App\Controller\PageController` (final, sans dépendance hormis `PhotoCredits`) :
  - `GET /la-maison` → `app_page_house` → `pages/maison.html.twig` ;
  - `GET /services` → `app_page_services` → `pages/services.html.twig` (expertise et certificat, entretien et réglages, location, essai, livraison assurée) ;
  - `GET /credits-photographiques` → `app_page_credits` → `pages/credits.html.twig`.
- Contenu statique en Twig, textes en dur (traduction plus tard). Toute personne, adresse ou téléphone cités sont **fictifs** ; téléphone dans la plage réservée aux œuvres de fiction (`01 99 00 xx xx`).
- **Crédits** : `App\Content\PhotoCredit` (`final readonly class` : `file`, `subject`, `author`, `licence`, `licenceUrl`, `sourceUrl`, `modified`) et `App\Content\PhotoCredits::all(): list<PhotoCredit>` (données en PHP, une entrée par fichier de `assets/images/` et de `fixtures/images/` issu de Wikimedia). `assets/images/CREDITS.md` reste la trace dans le dépôt ; un test vérifie que les deux couvrent les mêmes fichiers. La page indique « image recadrée / redimensionnée » quand `modified` (exigence CC BY-SA d'indiquer les modifications) et lie licence et source (liens sortants seulement, rien n'est chargé depuis l'extérieur).

### 6. Contact : vrai formulaire, périmètre strict

Recommandation retenue : un vrai formulaire (démonstrateur de validation et d'email, cohérent avec une maison qui reçoit sur rendez-vous), **sans relais vers des adresses arbitraires** (le point M2 de l'audit 10 reste le seul vecteur, celui-ci n'en ajoute pas).

- `GET|POST /contact` → `app_contact`, `App\Controller\ContactController` ; à côté du formulaire, coordonnées fictives et horaires.
- `App\Form\ContactFormType` **sans `data_class`** (un `readonly` ne peut pas être hydraté par le `DataMapper` du composant Form) : `name` (`NotBlank`, `Length(max: 100)`), `email` (`NotBlank`, `Email`, `Length(max: 180)`), `subject` (`ChoiceType` : Renseignement, Expertise, Entretien et réglage, Location, Autre), `message` (`NotBlank`, `Length(min: 10, max: 3000)`), `website` (non mappé, pot de miel masqué par une classe CSS, `autocomplete="off"`, `tabindex="-1"`). CSRF du composant Form, comme l'inscription.
- `App\Dto\ContactMessage` (`final readonly class`, construit par `ContactMessage::fromFormData(array)` après validation) → `App\Mailer\ContactMailer::send(ContactMessage): bool`.
- `ContactMailer` : destinataire **fixe** `%app.contact_to%`, expéditeur `%app.mailer_from%`, `Reply-To` = adresse saisie ; **aucune copie à l'expéditeur** ; templates `emails/contact.html.twig` / `.txt.twig` (échappement Twig) ; construction et envoi dans un `try` sur `\Throwable`, log de la seule classe de l'exception (même règle que l'ADR 0005 §6) ; retourne `false` en cas d'échec (message flash d'erreur, pas de 500).
- Limitation de débit : `framework.rate_limiter.contact_form` (`policy: sliding_window`, `limit: 3`, `interval: '15 minutes'`), clé = IP client ; consommée à **chaque POST** soumis (valide ou non) avant traitement ; refus → 429 avec le formulaire et un message. Pot de miel rempli → redirection « succès » sans envoi.
- Flux PRG : succès → flash + redirection vers `app_contact` ; invalide → 422 avec erreurs.
- Rien n'est stocké en base (pas d'entité `ContactMessage` : conservation et RGPD hors sujet).

### 7. Témoignages et réassurance : Twig statique

- `templates/home/_temoignages.html.twig` : 3 témoignages fictifs (`<figure><blockquote>…</blockquote><figcaption>prénom + initiale, pratique, ville</figcaption></figure>`), aucune entité.
- `templates/_partials/reassurance.html.twig` : 4 engagements (expertise et certificat, livraison assurée, essai de 14 jours, atelier d'entretien) réutilisés sur l'accueil, la fiche produit et le panier.
- Le pied de page rappelle que la maison est **fictive** et que le site est une démonstration (aucun paiement réel).

### 8. Front : fiche produit, gabarits, CSS, polices, images

- **Fiche produit** (`catalogue/show.html.twig`) : sélecteurs existants conservés (`h1`, `.product__price`, `.stock--ok`, `.stock--out`, `.product__description`) ; ajout d'une `<dl class="product-specs">` (une ligne par champ renseigné, « Certificat d'authenticité : fourni » si `hasCertificate`), d'une liste `.product-services` (`getIncludedServicesList()`), de la réassurance ; bloc absent si `hasTechnicalSheet()` est faux. Cartes du catalogue : `maker` sous le titre si renseigné (`.card__maker`), `.card__title` inchangé.
- **Gabarit** `base.html.twig` : logo texte en Cormorant (nom de la maison), navigation principale (La Maison, Collection, Services, Contact) + zone compte / panier (compteur `CartCounterComponent` et formulaire `.logout-form` inchangés), retour à la ligne en CSS sur mobile, **aucun JavaScript ajouté**. Pied de page en 4 colonnes : la maison (texte court, adresse fictive) ; collection (6 catégories) ; services ; informations (Contact, Crédits photographiques, mention « maison fictive, site de démonstration »).
- **Authentification** : mise en page en deux colonnes (photo d'atelier + carte du formulaire) ; champs et noms de formulaire inchangés. **Panier, commande, paiement factice** : habillage seulement (titres, filets, réassurance, mention « paiement simulé ») ; **aucune modification de la logique ni des attributs `data-*` / `data-action` des Live Components** ni des classes utilisées par les tests (`.cart-table`, `.cart-feedback`, etc.).
- **CSS** : plusieurs fichiers importés par `assets/app.js` (rendus en `<link>` distincts), pas d'`@import` :
  - `assets/styles/fonts.css` : `@font-face` Cormorant Garamond (graisses livrées, italique si livrée), `src: url('../fonts/<fichier>.woff2') format('woff2')`, `font-display: swap` ;
  - `assets/styles/app.css` : variables (`--font-title` et `--font-text` = `'Cormorant Garamond', Georgia, serif` ; `--font-ui` système inchangé), base, en-tête, pied de page, composants existants ;
  - `assets/styles/pages.css` : accueil, pages éditoriales, fiche technique, crédits, contact ;
  - `assets/app.js` : `import './styles/fonts.css'; import './styles/app.css'; import './styles/pages.css';`.
  - Les `url()` relatives sont réécrites par AssetMapper (constaté dans `CssAssetUrlCompiler`) ; **prérequis** : les woff2 doivent exister sous le nom cité, sinon erreur en dev / test (`strict`). Palette « salle de concert » conservée (or, bordeaux en aplat seulement) ; Cormorant pour titres, prix et texte éditorial (graisse 500, ≥ 1,1 rem), système pour navigation, boutons, formulaires et tableaux.
  - Préchargement facultatif de la graisse principale : `<link rel="preload" as="font" type="font/woff2" crossorigin href="{{ asset('fonts/…woff2') }}">`.
- **Images de décor** (`assets/images/`) servies par `asset('images/…')`. Convention à aligner sur les fichiers livrés : `bandeau-accueil.jpg`, `atelier.jpg`, `salle-de-concert.jpg`, `univers/<valeur de InstrumentCategory>.jpg` (`violin`, `viola`, `cello`, `double_bass`, `bow`, `accessory`) ; largeur ≤ 2000 px, ≤ 400 Ko chacune (poids du dépôt). `favicon.svg` (monogramme) remplace l'émoji en `data:`.
- **Liip** : vignettes en portrait 4:5 — `product_thumb` 480×600, `product_detail` 960×1200 (`outbound`). Après modification : `php bin/console liip:imagine:cache:remove` (sinon anciennes vignettes servies).

### 9. Back-office EasyAdmin

- `DashboardController::configureDashboard()` : `setTitle()` avec le nom de la maison (balisage HTML simple : nom + « Administration » en petit), `setFaviconPath('images/favicon.svg')`, `setTheme(Theme::new()->primaryColor('#7a1f2e', '#d4af5f')->grays(GrayScale::STONE)->radius('sm')->font(Font::System))`. **Jamais de nom de police en chaîne dans `font()`** (CDN Bunny Fonts). Mode clair / sombre laissé à EasyAdmin (pas de `disableDarkMode`, pas de schéma forcé) : les couleurs passent par `Theme`, qui gère les deux schémas.
- `configureAssets()` : `Assets::new()->addCssFile('styles/fonts.css')->addCssFile('styles/admin.css')`. `assets/styles/admin.css` ne touche **que la typographie** (titre de la marque, titres de page, `h1`/`h2` en Cormorant) et le logo : aucune couleur en dur, sinon le mode sombre casse. Aucune surcharge de template EasyAdmin.
- `ProductCrudController` :
  - `FormField::addFieldset('Fiche technique')` puis `maker`, `size`, `yearMade` (`IntegerField`, `setNumberFormat('%d')`, sinon « 1 926 »), `origin`, `woods`, `provenance` (`TextareaField`, hors index), `hasCertificate` (`BooleanField`, `renderAsSwitch(false)`), `includedServices` (`TextareaField`, aide « un service par ligne », hors index) ;
  - `FormField::addFieldset('Mise en avant')` puis `featured` (`BooleanField`, `renderAsSwitch(false)` : pas d'écriture depuis l'index, cohérent avec la règle du stock) ;
  - index : nom, `maker`, catégorie, prix, stock, `featured`, image ; `setSearchFields(['name', 'maker'])`.
- Libellés intégrés d'EasyAdmin toujours en anglais (`default_locale: en`) : hors périmètre (voir conséquences).

### 10. Catalogue de démo fictif

- `ProductFactory::catalogue()` renvoie désormais des tableaux associatifs (`@return list<array{name: string, category: InstrumentCategory, description: string, priceInCents: int, stock: int, image: string, maker?: string, size?: string, yearMade?: int, origin?: string, woods?: string, provenance?: string, hasCertificate?: bool, includedServices?: string, featured?: bool}>`) ; `AppStory` les passe tels quels à `createOne()` (après copie de l'image).
- `installerImage(string $fichier): string` (copie `fixtures/images/<fichier>`), repli sur l'image de catégorie si le fichier n'existe pas ; `installerImageDeCategorie(InstrumentCategory)` garde l'usage de `defaults()`. Les 6 images génériques restent dans `fixtures/images/`. Les nouvelles photos portent des **noms nouveaux** (cache Liip).
- **Ordre, catégories et quantités compatibles avec le plan de commandes d'`AppStory` (index 0 à 14 inchangés)** ; luthiers, ateliers et pièces **inventés** (aucune marque, aucune personne réelle, ni « Stradivarius », ni Guarneri, etc.) ; villes réelles admises (lieux, pas des marques). Descriptions de 2 à 3 phrases à rédiger dans ce ton :

| # | Nom | Cat. | Auteur | Taille | Année | Origine | Prix (centimes) | Stock | Cert. | Sélection |
|---|---|---|---|---|---|---|---|---|---|---|
| 0 | Violon « Aurore », Atelier Marest-Valclair | Violon | Atelier Marest-Valclair | 4/4 | 2019 | Lyon, France | 1 280 000 | 2 | oui | non |
| 1 | Violon 3/4 « Prélude », Atelier Marest-Valclair | Violon | Atelier Marest-Valclair | 3/4 | 2022 | Lyon, France | 480 000 | 3 | non | non |
| 2 | Violon d'Ottavio Belcastri, Crémone 1926 | Violon | Ottavio Belcastri | 4/4 | 1926 | Crémone, Italie | 3 850 000 | 1 | oui | oui |
| 3 | Alto « Sérénade » 40,5 cm, Atelier Corvelle | Alto | Atelier Corvelle | 40,5 cm | 2017 | Mirecourt, France | 1 590 000 | 2 | oui | non |
| 4 | Alto d'Ilse Morgenthal, 1964 | Alto | Ilse Morgenthal | 41 cm | 1964 | Markneukirchen, Allemagne | 2 980 000 | 1 | oui | oui |
| 5 | Violoncelle « Nocturne », Atelier Marest-Valclair | Violoncelle | Atelier Marest-Valclair | 4/4 | 2015 | Lyon, France | 2 450 000 | 2 | oui | oui |
| 6 | Violoncelle 7/8 de Gaspard Delorme-Rives, 1958 | Violoncelle | Gaspard Delorme-Rives | 7/8 | 1958 | Paris, France | 3 200 000 | 1 | oui | non |
| 7 | Contrebasse 3/4 « Grave », Atelier Brévannes | Contrebasse | Atelier Brévannes | 3/4 | 1972 | Mirecourt, France | 2 150 000 | 1 | oui | non |
| 8 | Archet de violon d'Émile Saint-Aubrac, vers 1934 | Archet | Émile Saint-Aubrac | 4/4 | 1934 | Paris, France | 1 180 000 | 1 | oui | oui |
| 9 | Archet de violoncelle, Atelier Saint-Aubrac | Archet | Atelier Saint-Aubrac | 4/4 | 2021 | Paris, France | 640 000 | 3 | oui | non |
| 10 | Archet de contrebasse à hausse allemande, Atelier Brévannes | Archet | Atelier Brévannes | 3/4 | 2020 | Mirecourt, France | 390 000 | 2 | non | non |
| 11 | Étui de violon en cuir pleine fleur, Sellerie Valmontier | Accessoire | Sellerie Valmontier | 4/4 | 2024 | France | 145 000 | 5 | non | non |
| 12 | Colophane d'atelier, coffret de trois pains | Accessoire | Atelier de la maison | — | — | France | 9 500 | 30 | non | non |
| 13 | Jeu de cordes en boyau filé argent pour violon, Filature d'Orvanne | Accessoire | Filature d'Orvanne | 4/4 | — | France | 18 500 | 20 | non | non |
| 14 | Sourdine en ébène et argent, Atelier Corvelle | Accessoire | Atelier Corvelle | — | — | Mirecourt, France | 6 900 | 12 | non | non |

- Bois indicatifs : instruments « table en épicéa (Alpes, Jura), fond et éclisses en érable ondé ou flammé, vernis à l'huile » ; archets « baguette en pernambouc, hausse en ébène, garnitures argent (maillechort pour #10) » ; étui « coque en peuplier, gainage cuir, intérieur velours » ; sourdine « ébène ». Provenance pour les pièces anciennes (collection privée, succession, restauration par l'atelier de la maison). Services inclus pour les instruments et archets (réglage personnalisé, étui, assurance transport, essai de 14 jours, premier entretien offert).
- Après chargement : stocks attendus #5 = 1, #9 = 2, #3 = 1, #12 = 27, #13 = 18, #14 = 11 ; inchangés #0, #11, #1, #7 ; les 4 pièces de la sélection gardent un stock ≥ 1.
- Photos de produit : éviter tout instrument célèbre identifiable (une photo de musée légendée sous un nom fictif serait trompeuse) ; à défaut de photo dédiée, repli sur l'image de catégorie.

### 11. Lots d'exécution

**Lot 0 — prérequis (agents de téléchargement, en cours)** : `assets/fonts/*.woff2` + `OFL.txt`, `assets/images/**` + `CREDITS.md`, photos produits dans `fixtures/images/`. Lister les fichiers réels avant les lots 3 et 5 (noms à reporter dans `fonts.css`, les gabarits, `PhotoCredits` et `catalogue()`).

**Lot 1 — `dev-symfony` : modèle et marque**
- `src/Entity/Product.php` (§2), `src/Repository/ProductRepository.php` (`findFeatured`).
- `config/services.yaml` (`app.brand_name`, `app.mailer_from`, `app.contact_to`), `config/packages/twig.yaml` (global `brand_name`).

**Lot 2 — `migrations`** : `make:migration`, relecture (9 colonnes, défauts `0` sur les booléens, `down()` complet, rien d'autre dans le diff), `doctrine:migrations:migrate -n` en dev, base de test recréée par les tests (vérifier `app_test`).

**Lot 3 — `dev-symfony` : EasyAdmin** (§9)
- `src/Controller/Admin/DashboardController.php`, `src/Controller/Admin/ProductCrudController.php`, `assets/styles/admin.css` (créé), `assets/styles/fonts.css` (créé, partagé), `assets/images/favicon.svg` (créé).

**Lot 4 — `dev-symfony` : site public** (§4, §5 hors contact, §7, §8)
- Créés : `src/Controller/HomeController.php`, `src/Controller/PageController.php`, `src/Content/PhotoCredit.php`, `src/Content/PhotoCredits.php`, `templates/home/index.html.twig`, `templates/home/_temoignages.html.twig`, `templates/pages/maison.html.twig`, `templates/pages/services.html.twig`, `templates/pages/credits.html.twig`, `templates/_partials/reassurance.html.twig`, `assets/styles/pages.css`.
- Modifiés : `src/Controller/CatalogueController.php` (retrait de `/`), `templates/base.html.twig`, `templates/catalogue/index.html.twig`, `templates/catalogue/show.html.twig`, `templates/security/login.html.twig`, `templates/registration/register.html.twig`, `templates/cart/index.html.twig`, `templates/checkout/index.html.twig`, `templates/order/index.html.twig`, `templates/order/show.html.twig`, `templates/payment/fake.html.twig`, `templates/components/*.html.twig` (balisage visuel seulement, si nécessaire), `templates/emails/order_confirmation.html.twig` et `.txt.twig` (nom de la maison, styles inline autorisés dans les emails, police en pile `'Cormorant Garamond', Georgia, serif` sans chargement), `assets/styles/app.css`, `assets/app.js`, `config/packages/liip_imagine.yaml`.

**Lot 5 — `dev-symfony` : contact** (§6)
- Créés : `src/Controller/ContactController.php`, `src/Form/ContactFormType.php`, `src/Dto/ContactMessage.php`, `src/Mailer/ContactMailer.php`, `templates/contact/index.html.twig`, `templates/emails/contact.html.twig`, `templates/emails/contact.txt.twig`.
- Modifiés : `config/packages/framework.yaml` ou `config/packages/rate_limiter.yaml` (créé) pour `contact_form`, `config/services.yaml` (liaison `$contactTo`, si besoin).

**Lot 6 — `testeur` : données de démo et tests**
- Modifiés : `src/Factory/ProductFactory.php` (§10), `src/Story/AppStory.php`.
- **Tests cassés à adapter** :
  - `tests/Mailer/OrderConfirmationMailerTest.php` l. 46 et `tests/Controller/FakePaymentControllerTest.php` l. 118 : nom d'expéditeur « Boutique cordes frottées » → `L'Âme & l'Archet` (adresse `boutique@exemple.test` inchangée) ;
  - `tests/Fixtures/AppStoryTest.php` l. 43 à 54 : noms et stocks du catalogue → référencer `ProductFactory::catalogue()[i]['name']` plutôt que des chaînes, valeurs du §10 ;
  - `tests/Controller/CatalogueControllerTest.php::testLAccueilEtLeCatalogueServentLeMemeContenu` : `/` ne liste plus le catalogue → remplacer par « `/catalogue` liste tous les produits » et « `/` ne montre que la sélection » ;
  - à surveiller : `AdminProduitTest` (formulaire `Product[...]` enrichi, cases non cochées par défaut ; ne devrait pas casser), tests utilisant `'imageFilename' => 'violon.jpg'` (fichier conservé).
- **Tests à ajouter** :
  - `tests/Entity/ProductTest.php` : défauts `featured` / `hasCertificate` à `false`, `getIncludedServicesList()` (lignes vides, espaces, `\r\n`), `hasTechnicalSheet()` ;
  - `tests/Repository/ProductRepositoryTest.php` : `findFeatured()` (sélection seulement, stock > 0, limite, ordre) ;
  - `tests/Controller/HomeControllerTest.php` : 200, `h1` = nom de la maison, sélection limitée aux produits `featured` en stock, section absente sans sélection, 6 liens d'univers vers `/catalogue?category=…`, présence des témoignages et de la réassurance ;
  - `tests/Controller/CatalogueControllerTest.php` : fiche technique affichée (`.product-specs` contient auteur, année, origine, « Certificat ») et absente si vide ; `.card__maker` ;
  - `tests/Controller/PageControllerTest.php` : `/la-maison`, `/services`, `/credits-photographiques` en 200 ; lien « Crédits photographiques » présent dans le pied de page de `/` ; chaque crédit affiché (auteur, licence, lien source) ;
  - `tests/Controller/ContactControllerTest.php` : envoi valide → redirection, 1 email vers `maison@exemple.test`, `Reply-To` = expéditeur, aucun email vers l'adresse saisie ; invalide → 422, 0 email ; pot de miel → redirection, 0 email ; 4ᵉ POST depuis la même IP → 429, 0 email (remise à zéro du limiteur en `setUp()` via `limiter.contact_form` → `create(ip)->reset()`, ou une IP distincte par test via `REMOTE_ADDR`) ;
  - `tests/Mailer/ContactMailerTest.php` : échec du transport → `false`, log sans message d'exception ;
  - `tests/Content/PhotoCreditsTest.php` : chaque fichier image de `assets/images/` (hors `favicon.svg`) et chaque photo de `catalogue()` a un crédit (auteur, licence, `sourceUrl` en `https://`) et figure dans `CREDITS.md` ;
  - `tests/Fixtures/AppStoryTest.php` : au moins 3 produits en sélection et en stock après chargement ; chaque image de `catalogue()` existe dans `fixtures/images/` ;
  - `tests/Controller/Admin/AdminProduitTest.php` : création avec fiche technique et `featured` coché, persistance des valeurs ; `tests/Controller/Admin/AdminAccesTest.php` : titre du tableau de bord contenant le nom de la maison ;
  - `tests/Architecture/AucuneRessourceExterneTest.php` (fonctionnel) : sur `/`, `/produit/{id}`, `/connexion` et une page admin, aucun `<link href>`, `<script src>`, `<img src>` ni `url()` vers `http(s)://` ou `//` (garde contre un CDN, Bunny Fonts compris) ;
  - test du nom de la maison : `title` de `/` contient `L'Âme & l'Archet`.

**Lot 7 — `verificateur`** : PHPUnit, lints, `debug:asset-map` (fonts et images résolues, aucune erreur `strict`), PHPStan, PHP-CS-Fixer. Puis, en dev : `liip:imagine:cache:remove`, `doctrine:fixtures:load -n`, contrôle visuel navigateur par l'utilisateur (clair / sombre dans EasyAdmin, mobile).

**Ensuite** : `redacteur-docs` met à jour `docs/architecture/database-schema.md` (9 colonnes) et `docs/architecture/overview.md` (routes, `PhotoCredits`, contact) ; `auditeur-securite` relit le formulaire de contact.

## Alternatives écartées

- **Enums `Wood` / `Origin`** : plusieurs bois par pièce (collection ou JSON), accessoires sans bois, liste d'origines ouverte ; aucun filtre prévu qui le justifie.
- **Colonne JSON `specs` ou entité EAV `ProductSpec`** : souple mais sans validation par champ, édition EasyAdmin pénible, requêtes plus lourdes ; une fiche de 8 champs connus est mieux servie par des colonnes typées.
- **Recopier la fiche technique dans `OrderItem`** : 7 colonnes pour une information non affichée dans l'historique ; le nom du produit porte déjà l'auteur (§2).
- **Sélection calculée** (plus chers, plus récents, `featuredRank` entier) : pas de contrôle éditorial, ou complexité inutile.
- **Entités `Testimonial` / `Page` (mini-CMS)** : aucun besoin d'édition en back-office ; Twig suffit et se traduira avec Symfony Translation.
- **`TemplateController` dans `routes.yaml`** pour les pages : pas de contrôleur, mais la page des crédits a besoin de données et un contrôleur nommé se teste plus clairement.
- **Contact en simple page d'informations** : solution de repli valable (aucune surface d'attaque), écartée car le formulaire, borné (destinataire fixe, CSRF, limiteur, pot de miel), apporte un vrai démonstrateur de validation pour un coût faible.
- **Copie de l'email à l'expéditeur / stockage des messages en base** : relais vers des adresses arbitraires (aggrave M2) ; conservation de données personnelles sans besoin.
- **`readonly` DTO comme `data_class` du formulaire** : le `DataMapper` écrit les propriétés après construction (erreur sur une propriété `readonly`) ; le DTO est construit après validation.
- **`Theme::font('Cormorant Garamond')`** : chargement depuis Bunny Fonts (ressource externe) ; **surcharge de `layout.html.twig` d'EasyAdmin** : fragile aux mises à jour ; **couleurs en dur dans `admin.css`** : casse le mode sombre.
- **Un seul `app.css` avec `@import`** : fonctionne avec AssetMapper 7.4 (réécriture constatée) mais télécharge en cascade ; les imports depuis `app.js` donnent des `<link>` parallèles.
- **Police d'interface web (Inter, etc.)** : poids supplémentaire sans gain ; système conservé.
- **Bandeaux en `background-image`** : pas de texte alternatif, tentation du `style=` inline.

## Conséquences

- Une migration (`product` : 9 colonnes) ; aucune sur `order`, `order_item`, `user`. Snapshot, workflow `order_process`, `PaymentGatewayInterface`, logique du panier et des Live Components inchangés.
- `/` change de contenu : les liens et redirections vers `app_home` restent valides ; l'ancien double routage disparaît.
- Les vignettes Liip changent de format : vider le cache après déploiement ; les snapshots `OrderItem.productImage` des anciennes commandes restent affichables (fichiers conservés, ADR 0005).
- `PhotoCredits` et `CREDITS.md` doivent être tenus à jour à chaque ajout de photo (le test le rappelle) ; les photos alourdissent le dépôt (budget ≈ 400 Ko par image).
- Nouveau point d'entrée anonyme qui envoie un email (contact) : borné par destinataire fixe et limiteur ; à intégrer à l'audit avant préproduction. Le compteur du limiteur vit dans le cache applicatif (remis à zéro par `cache:clear`, comme la limitation de connexion).
- Les textes éditoriaux sont en dur dans Twig : à passer en `|trans` avec la traduction anglaise.
- EasyAdmin reste en anglais pour ses libellés intégrés tant que `default_locale` vaut `en` ; passer à `fr` touche aussi les messages de validation et la détection du message de blocage de connexion (point ouvert existant) : tâche séparée.
- `fixtures/generer-images.php` et les 6 images génériques restent (repli des factories et des tests).
