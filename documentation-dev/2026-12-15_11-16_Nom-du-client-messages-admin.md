# Nom du client sur la fiche d'un message de contact (admin)

- **Date** : 2026-12-15 11:16
- **Branche** : main

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | modification, vérification statique, rédaction de la fiche |

**Échecs et reprises** : tests fonctionnels non lancés pendant le passage de `verificateur` (lancé pour le correctif CSRF, même base `app_test`).

## Fichier(s) modifié(s)

- `src/Controller/Admin/ContactRequestCrudController.php` — modifié

## Résumé des changements

- Champ « Client » de la fiche d'un message : `formatValue()` affiche « Prénom Nom (email) », ou l'email seul si le client n'a ni prénom ni nom, au lieu de « User #<uuid> ». Le lien vers la fiche du client est conservé.

## Raison

Demande de l'utilisateur : l'identifiant UUID n'était pas lisible pour l'administrateur.

## Vérification

PHPStan OK, PHP-CS-Fixer OK, `lint:container` OK ; `tests/Controller/Admin --filter Contact` OK (5 tests, 15 assertions), lancés après `verificateur`. Rendu dans le navigateur non vérifié.

## Mémoire

Inchangé.

## Message de commit proposé

```
feat: nom et prénom du client sur la fiche d'un message de contact
```
