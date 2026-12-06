# Photos : traitement unifié et photos studio CC0 du Met

- **Date** : 2026-12-05 23:19
- **Branche** : feature/14-Design

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | diagnostic sur planche contact (fonds disparates, saturation, vitrine claire éblouissante en sombre), cahiers des charges, choix des photos avec l'utilisateur et correspondance produit ↔ photo, retouche « vernis brun-rouge » (alto Morgenthal) et rechargement des fixtures, fiche et mémoire |
| dev-symfony | sonnet | traitement CSS des photos : fin de `--vitrine` et du `multiply`, filtre commun `--photo-filter` par mode, filet galerie 1px, survol en opacité, bandeaux moins hauts ; PHPUnit OK |
| general-purpose | opus | recherche et téléchargement de 31 candidats CC0 (Met Open Access, département des instruments), métadonnées dans `candidats.json` ; archets seulement en noir et blanc ; ni colophane, ni cordes, ni sourdine |
| dev-symfony | sonnet | intégration : 8 photos produit, 5 univers, 2 bandeaux, crédits, suppression des fichiers remplacés, `liip:imagine:cache:remove`, fixtures ; retouche « table brun-rouge » (alto Sérénade) ; PHPUnit OK |
| verificateur | haiku | PHPUnit (302 tests), lints, PHPStan, PHP-CS-Fixer, `debug:asset-map`, existence des images citées, cohérence `credits.json` ↔ fichiers, absence de `--vitrine` / `mix-blend-mode` : OK |

**Échecs et reprises** : la recherche de photos a d'abord été bloquée un temps par le pare-feu du Met (trop de requêtes sur l'API de recherche) ; reprise par le CSV Open Access et une requête toutes les 1,5 s.

## Fichier(s) modifié(s)

- `assets/styles/app.css` — modifié
- `assets/styles/pages.css` — modifié
- `templates/home/index.html.twig` — modifié
- `src/Factory/ProductFactory.php` — modifié
- `tests/Fixtures/AppStoryTest.php` — modifié
- `assets/images/credits.json` — modifié
- `assets/images/CREDITS.md` — modifié
- `assets/images/bandeau-volute.jpg` — créé
- `assets/images/bandeau-eclisse.jpg` — créé
- `assets/images/univers-violon.jpg` — modifié (remplacé)
- `assets/images/univers-alto.jpg` — modifié (remplacé)
- `assets/images/univers-violoncelle.jpg` — modifié (remplacé)
- `assets/images/univers-contrebasse.jpg` — modifié (remplacé)
- `assets/images/univers-accessoire.jpg` — modifié (remplacé)
- `assets/images/hero-violon.jpg` — supprimé
- `assets/images/hero-salle-concert.jpg` — supprimé
- `fixtures/images/met-503010-violon.jpg` — créé
- `fixtures/images/met-504514-violon.jpg` — créé
- `fixtures/images/met-503045-violon.jpg` — créé
- `fixtures/images/met-505718-alto.jpg` — créé
- `fixtures/images/met-503931-alto.jpg` — créé
- `fixtures/images/met-505461-violoncelle.jpg` — créé
- `fixtures/images/met-503234-violoncelle.jpg` — créé
- `fixtures/images/met-503176-contrebasse.jpg` — créé
- `fixtures/images/violon-1.jpg` — supprimé
- `fixtures/images/violon-2.jpg` — supprimé
- `fixtures/images/violon-4.jpg` — supprimé
- `fixtures/images/alto-1.jpg` — supprimé
- `fixtures/images/alto-2.jpg` — supprimé
- `fixtures/images/violoncelle-1.jpg` — supprimé
- `fixtures/images/violoncelle-2.jpg` — supprimé
- `fixtures/images/contrebasse-1.jpg` — supprimé

## Résumé des changements

- Photos produit en `object-fit: cover` sur `--surface-2`, sans vitrine claire ni `multiply`. Un filtre commun `--photo-filter` s'applique par mode (clair `saturate(.82) contrast(.97)`, sombre `saturate(.78) brightness(.86) contrast(1.02)`) aux photos produit et de décor, avec un filet intérieur de 1px.
- Bandeau d'accueil ramené à 32rem de haut au plus, bandeau de fin en 21:9, univers en 4:5, survol en opacité seulement.
- Photos studio CC0 du Met (fond gris neutre homogène) pour 3 violons, 2 altos, 2 violoncelles et la contrebasse. Les bandeaux passent à une volute (« Francesca ») et à une éclisse (Amati), et 5 vignettes d'univers sur 6 sont remplacées.
- Photos conservées : archets (le Met ne les a qu'en noir et blanc), étui de violon (l'étui du Met est celui d'un violoncelle), colophane, cordes, sourdine, `univers-archet.jpg`, photos d'atelier et de la maison, 6 images génériques.
- Crédits : 15 entrées Met (CC0, cités par courtoisie) et mention « pièces réelles présentées sous des noms fictifs ». Descriptions des deux altos alignées sur les photos (vernis brun-rouge).

## Raison

Retour de l'utilisateur : photos « too much », et mauvais contraste en mode sombre (vitrine claire éblouissante, fonds disparates). L'utilisateur a choisi de remplacer instruments et décor par les photos du Met et de garder les autres faute de mieux.

## Vérification

`verificateur` : **OK**. 302 tests et 1337 assertions passent, ainsi que les lints, PHPStan, PHP-CS-Fixer et `debug:asset-map`. Les images citées existent et `credits.json` est cohérent avec les fichiers. Rendu dans le navigateur pas encore contrôlé.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Décisions » (photos), « Points ouverts » (Design, données de démo).

## Message de commit proposé

```
feat: photos studio CC0 du Met et traitement unifié des photos (filtre commun, cadre galerie)
```
