# Installation des bundles (étape 3)

- **Date** : 2026-12-02 09:52
- **Branche** : feature/04-bundles

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, rédaction de la fiche, mise à jour de la mémoire |
| dev-symfony | sonnet | installation des bundles de l'étape 3, recettes appliquées ; lints et `cache:clear` OK |
| verificateur | haiku | PHPUnit (aucun test), `lint:container`, `lint:twig`, `lint:yaml`, extension GD : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `config/bundles.php` — modifié
- `config/reference.php` — modifié
- `importmap.php` — modifié
- `assets/controllers.json` — modifié
- `phpunit.dist.xml` — modifié
- `.gitignore` — modifié
- `config/packages/liip_imagine.yaml` — créé
- `config/packages/vich_uploader.yaml` — créé
- `config/packages/workflow.yaml` — créé
- `config/packages/twig_component.yaml` — créé
- `config/packages/zenstruck_foundry.yaml` — créé
- `config/routes/easyadmin.yaml` — créé
- `config/routes/liip_imagine.yaml` — créé
- `config/routes/ux_live_component.yaml` — créé
- `src/DataFixtures/AppFixtures.php` — créé
- `src/Story/AppStory.php` — créé
- `PLAN.md` — modifié (cases de l'étape 3 cochées)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- `extra.symfony.allow-contrib` passé de `false` à `true` (booléen) : requis par les recettes contrib de Vich et Liip.
- Installés : `vich/uploader-bundle` 3.0.0, `liip/imagine-bundle` 2.19.0, `easycorp/easyadmin-bundle` 5.10.4, `symfony/ux-twig-component` 3.8.0, `symfony/ux-live-component` 3.8.1, `symfony/workflow` 7.4.24 (absent du `--webapp`), `symfony/uid` 7.4.21 (dépendance) ; `symfony/ux-turbo` 3.8.0 déjà présent.
- En `--dev` : `doctrine/doctrine-fixtures-bundle` ^4.3, `zenstruck/foundry` ^2.17.
- Seule la configuration des recettes est conservée : Liip en driver `gd`, Vich `db_driver: orm` sans mapping, `workflow.yaml` vide.
- `declare(strict_types=1);` ajouté dans `AppFixtures.php` et `AppStory.php`, créés par les recettes.

## Raison

Étape 3 de `PLAN.md` : installer les bundles de la stack applicative (CLAUDE.md §2.2).

## Vérification

Verdict de `verificateur` : **OK**. `lint:container`, `lint:twig templates/` (1 fichier) et `lint:yaml config/` (32 fichiers) passent, et l'extension GD est chargée. PHPUnit passe mais n'exécute aucun test, car aucun n'existe encore.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, À faire (étape 3 cochée), Points ouverts (`allow-contrib` résolu, ajout de `config/bundles.php` à l'exception `strict_types`).

## Message de commit proposé

```
feat: installer les bundles (Vich, Liip, EasyAdmin 5, UX, Workflow, Fixtures, Foundry)
```
