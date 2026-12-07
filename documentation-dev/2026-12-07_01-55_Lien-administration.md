# Lien « Administration » dans l'en-tête du site

- **Date** : 2026-12-07 01:55
- **Branche** : feature/14-Design

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Diagnostic (aucun lien vers `/admin` sur le site), ajout des liens et du test, fiche |
| verificateur | haiku | OK : 334 tests, 1455 assertions ; lint ; PHPStan ; CS |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `templates/base.html.twig` — modifié
- `tests/Controller/Admin/AdminAccesTest.php` — modifié
- `documentation-dev/2026-12-07_01-55_Lien-administration.md` — créé

## Résumé des changements

- Pour `ROLE_ADMIN` seulement : lien « Administration » dans la barre de compte et icône tableau de bord dans les actions de l'en-tête, vers la route `admin`, avec `data-turbo="false"` (le back-office a sa propre mise en page et ses assets).
- Test : un administrateur voit le lien, un client non.

## Raison

L'utilisateur ne trouvait pas le back-office : aucun lien n'y menait depuis le site, il fallait saisir `/admin` à la main.

## Vérification

`verificateur` : OK (334 tests).

## Mémoire

Inchangé.

## Message de commit proposé

```
feat: lien vers l'administration dans l'en-tête pour les administrateurs
```
