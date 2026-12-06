# Refonte visuelle « galerie claire »

- **Date** : 2026-12-05 19:55
- **Branche** : feature/14-Design

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | analyse du thème existant, choix de direction avec l'utilisateur, cahier des charges (palette avec contrastes calculés, typographie, règles de sobriété), rédaction de la fiche et mise à jour de la mémoire |
| dev-symfony | sonnet | réécriture complète de `app.css` et `pages.css`, simplification du balisage (plus de texte sur photo, icônes de réassurance retirées), thème EasyAdmin, emails ; lint Twig et PHPUnit OK |
| verificateur | haiku | PHPUnit (293 tests), lints, PHPStan, PHP-CS-Fixer, `debug:asset-map`, contrôle des `url()` : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `assets/styles/app.css` — modifié (réécrit)
- `assets/styles/pages.css` — modifié (réécrit)
- `assets/styles/admin.css` — modifié
- `assets/images/favicon.svg` — modifié
- `src/Controller/Admin/DashboardController.php` — modifié
- `templates/base.html.twig` — modifié
- `templates/home/index.html.twig` — modifié
- `templates/pages/maison.html.twig` — modifié
- `templates/_partials/reassurance.html.twig` — modifié
- `templates/emails/order_confirmation.html.twig` — modifié
- `templates/emails/contact.html.twig` — modifié

## Résumé des changements

- Palette « galerie claire » : ivoire `#f6f3ed`, encre `#1a1917`, gris chaud `#5c574f`, filets `#d8d2c7`, bordeaux profond `#5a1a24` réservé au survol ; plus d'or, de dégradé, d'ombre ni de halo.
- Cormorant Garamond pour les titres seulement (graisses 300–400) ; texte, navigation, boutons, prix et formulaires en police système ; métadonnées en petites capitales espacées.
- Boutons encre à angles droits, filets 1px, focus visible `outline` encre.
- Aucun texte posé sur une photo : bandeau d'accueil en deux colonnes, photos suivies de leur légende.
- Cartes produit sans bordure, fond ni ombre ; fiche technique en lignes à filets ; réassurance sans icônes.
- EasyAdmin : `primaryColor('#1a1917', '#e8e2d6')`, `radius('none')`, `GrayScale::STONE`, `Font::System`. Emails alignés sur la palette.
- Aucune migration, aucune logique modifiée, classes ciblées par les tests conservées.

## Raison

L'utilisateur trouvait le thème « salle de concert » (fond sombre, or, halo bordeaux) peu raffiné et voulait un rendu plus sobre et plus classe. Il a choisi la direction « galerie claire » et une refonte limitée au visuel.

## Vérification

`verificateur` : **OK**. 293 tests et 1305 assertions passent, ainsi que les lints conteneur, Twig et YAML, PHPStan et PHP-CS-Fixer. `debug:asset-map` ne signale aucune erreur, et aucune `url()` ne pointe vers un fichier absent ou externe. Rendu dans le navigateur pas encore contrôlé.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Décisions » (Design galerie claire), « Points ouverts » (Design).

## Message de commit proposé

```
style: refonte visuelle « galerie claire » (ivoire et encre, sans or ni superpositions)
```
