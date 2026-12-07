# État des lieux et catalogue attribué à de vrais luthiers

- **Date** : 2026-12-06 23:56
- **Branche** : feature/14-Design

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | État des lieux du projet (stack, lint, migrations, PHPStan, CS, 302 tests : tout OK) ; recherche des photos Met et des cotes de vente ; brief ; correctif d'affichage des archets ; mémoire ; fiche |
| dev-symfony | sonnet | Catalogue réécrit (15 fiches, vrais luthiers), 8 photos Met téléchargées et traitées, 8 photos retirées, crédits, textes de fiction, tests adaptés ; 303 tests OK |
| verificateur | haiku | OK (303 tests, lint, PHPStan, CS, chargement des fixtures) |
| session principale | opus (claude-opus-5-5) | Archets affichés entiers (`photo--entiere`, `object-fit: contain`) au lieu d'un recadrage portrait illisible |
| verificateur | haiku | OK (303 tests, lint, PHPStan, CS, asset map) |

**Échecs et reprises** : l'ancienne recherche de l'API du Met (`/v1/search`) est retirée → `/v1.1/search` ; limitation de débit (403) contournée par des requêtes espacées. Pas de GD sur l'hôte : images traitées dans le conteneur `php` par `dev-symfony`.

## Fichier(s) modifié(s)

- `src/Factory/ProductFactory.php` — modifié
- `tests/Fixtures/AppStoryTest.php` — modifié
- `assets/images/credits.json` — modifié
- `assets/images/CREDITS.md` — modifié
- `assets/styles/app.css` — modifié
- `templates/_partials/product_image.html.twig` — modifié
- `templates/pages/maison.html.twig` — modifié
- `templates/pages/credits.html.twig` — modifié
- `fixtures/images/met-504401-violon.jpg` — créé
- `fixtures/images/met-504515-violon.jpg` — créé
- `fixtures/images/met-504403-alto.jpg` — créé
- `fixtures/images/met-504404-violoncelle.jpg` — créé
- `fixtures/images/met-501551-contrebasse.jpg` — créé
- `fixtures/images/met-504517-archet.jpg` — créé
- `fixtures/images/met-504518-archet.jpg` — créé
- `fixtures/images/met-503154-archet.jpg` — créé
- `fixtures/images/met-503010-violon.jpg` — supprimé
- `fixtures/images/met-503045-violon.jpg` — supprimé
- `fixtures/images/met-505718-alto.jpg` — supprimé
- `fixtures/images/met-505461-violoncelle.jpg` — supprimé
- `fixtures/images/met-503176-contrebasse.jpg` — supprimé
- `fixtures/images/archet-1.jpg` — supprimé
- `fixtures/images/archet-2.jpg` — supprimé
- `fixtures/images/archet-3.jpg` — supprimé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-06_23-56_Catalogue-vrais-luthiers.md` — créé

## Résumé des changements

- Catalogue : 11 pièces de vrais luthiers historiques — violons Gemünder (14 500 €), Pique 1803 (68 000 €), Testore 1737 (115 000 €) ; altos Gemünder (16 500 €), Banks 1791 (24 000 €) ; violoncelles Gemünder (32 000 €), attribué à Pique (75 000 €) ; contrebasse Plumerel (45 000 €) ; archets Voirin (26 000 €), Lamy (8 500 €), James Dodd (4 500 €) — et 4 accessoires de vraies marques (BAM, Bernardel, Pirastro, sourdines métal + Tourte).
- Chaque photo d'instrument ou d'archet est une pièce du Met du luthier annoncé ; Stradivari, Vuillaume et Cristofori retirés des produits.
- Descriptions limitées aux faits biographiques ; `provenance` vide ; pièces anciennes en stock 1.
- Test « aucune marque réelle » remplacé par un test de cohérence luthier ↔ auteur de la photo et un test d'absence des anciens noms fictifs.
- Archets affichés entiers dans les vignettes, la fiche et le panier.

## Raison

Demande de l'utilisateur : des références réelles plutôt qu'un catalogue inventé, avec des prix élevés mais crédibles. Prix = cote d'enchères publiée (Amati, Brompton's, Sotheby's, Freeman's) × 1,5 à 2 (prix de marchand) ; Plumerel estimé faute de cote. La maison « L'Âme & l'Archet » reste fictive et aucun instrument n'est vendu.

## Vérification

`verificateur` : OK (303 tests, 1358 assertions ; lint conteneur / Twig / YAML ; PHPStan niveau 6 ; PHP-CS-Fixer ; fixtures rechargées). Rendu visuel à contrôler dans le navigateur.

## Mémoire

`.claude/MEMORY.md` : Point de reprise, Décisions (« Catalogue réel »), Points ouverts (« Données de démo »).

## Message de commit proposé

```
feat: catalogue de démo attribué à de vrais luthiers (photos Met CC0)
```
