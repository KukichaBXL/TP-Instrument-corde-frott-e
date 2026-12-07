# Compte administrateur de démo : admin@admin.com / Webdev2026

- **Date** : 2026-12-07 02:02
- **Branche** : feature/14-Design

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Changement du compte admin de démo, test de garde, documentation, mémoire, fiche |
| verificateur | haiku | ÉCHEC : PHPStan, assertion tautologique (`assertSame` sur une constante) dans `AppStoryTest` |
| session principale | opus (claude-opus-5-5) | Assertion et import inutile retirés |
| verificateur | haiku | OK : 335 tests, 1458 assertions ; lint ; PHPStan ; CS |

**Échecs et reprises** : premier passage de `verificateur` en échec (PHPStan `staticMethod.alreadyNarrowedType`), corrigé par la session principale puis revérifié.

## Fichier(s) modifié(s)

- `src/Factory/UserFactory.php` — modifié
- `src/Story/AppStory.php` — modifié
- `tests/Fixtures/AppStoryTest.php` — modifié
- `tests/Controller/Admin/AdminUtilisateurTest.php` — modifié
- `docs/devops/docker-setup.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-07_02-02_Compte-admin-demo.md` — créé

## Résumé des changements

- `UserFactory::ADMIN_EMAIL` = `admin@admin.com` et `ADMIN_MOT_DE_PASSE` = `Webdev2026`, appliqués par `UserFactory::admin()` (fixtures et tests) ; client inchangé (`client@exemple.test` / `demo1234`).
- Test de garde : après `AppStory`, `admin@admin.com` existe, a `ROLE_ADMIN` et le mot de passe `Webdev2026` est valide.
- Documentation et mémoire mises à jour ; fixtures rechargées.

## Raison

Demande explicite de l'utilisateur, qui veut des identifiants d'administration simples et définitifs (« que ça reste comme ça »).

## Vérification

`verificateur` : OK (335 tests) après une reprise.

## Mémoire

`.claude/MEMORY.md` : Point de reprise (comptes), Décisions (compte admin de démo à ne jamais modifier), Points ouverts (H1).

## Message de commit proposé

```
feat: compte administrateur de démo admin@admin.com
```
