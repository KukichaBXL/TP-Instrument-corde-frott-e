# Refonte visuelle du site public : thème « salle de concert »

- **Date** : 2026-12-04 12:23
- **Branche** : feature/14-Design (renommée depuis `feature/14-CI-preprod`)

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Recueil des choix utilisateur (Claude réalise, ambiance « salle de concert », tout le site public), orchestration, rédaction de la fiche |
| dev-symfony | sonnet | Réécriture de `app.css` (variables, sombre or et bordeaux), bandeau d'accueil, email de confirmation ; 229 tests OK |
| verificateur | haiku | Tests, lints, asset-map, PHPStan, PHP-CS-Fixer : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `assets/styles/app.css` — modifié
- `templates/catalogue/index.html.twig` — modifié
- `templates/emails/order_confirmation.html.twig` — modifié
- `documentation-dev/2026-12-04_12-23_Refonte-design-salle-de-concert.md` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- `app.css` réécrit, organisé par sections et piloté par des variables CSS (palette, polices, espacements `--space-1..5`, rayons, ombre, focus, couleurs des messages) ; un seul fichier, car AssetMapper ne réécrit pas les `@import` CSS (URL avec empreinte).
- Palette : fond `#14100e`, surfaces `#1f1916` / `#2a211d`, texte `#f1e8dc` (15,6:1), atténué `#b8a999` (8,3:1), or `#d4af5f` (9,1:1), bordeaux `#7a1f2e` en aplat seulement (texte blanc 10,2:1), jamais en couleur de texte.
- Typographie : titres `'Playfair Display', 'Didot', 'Bodoni MT', Palatino, Georgia, serif` ; texte Georgia ; interface en `system-ui` ; aucune police externe ni CDN.
- Cartes produit avec survol doré, boutons bordeaux bordés d'or, tableaux sombres (défilement horizontal du panier sur mobile), formulaires d'authentification en cartes, boîte de paiement factice (succès en or), `prefers-reduced-motion` respecté.
- Bandeau `.hero` sur la page d'accueil (route `app_home`, sans catégorie, page 1).
- Email de confirmation : styles inline, fond clair, titre et filets bordeaux et or, textes et liens inchangés.
- Balisage Twig et sélecteurs des tests préservés ; aucun `style=` ni JavaScript ajouté dans les templates du site ; EasyAdmin non touché.

## Raison

Personnalisation du design demandée par l'utilisateur, réalisée avant l'étape 13 (la mise en ligne sera discutée avec le formateur).

## Vérification

Verdict de `verificateur` : **OK** — PHPUnit 229 tests / 712 assertions, `lint:container`, `lint:twig` (17), `lint:yaml` (33), `debug:asset-map` sans erreur, PHPStan niveau 6 sans erreur, PHP-CS-Fixer 0 fichier à corriger. Rendu contrôlé par `curl` seulement (200 sur `/`, `/catalogue?category=cello`, `/connexion`, `/inscription`, `/panier`) : contrôle visuel navigateur (mobile, `.hero`, erreurs d'inscription) à faire par l'utilisateur.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, Décisions (thème), Points ouverts (design).

## Message de commit proposé

```
feat: refonte visuelle du site public, thème salle de concert (sombre, or et bordeaux)
```
