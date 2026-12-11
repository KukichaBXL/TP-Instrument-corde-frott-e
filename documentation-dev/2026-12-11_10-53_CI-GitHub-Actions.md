# CI GitHub Actions (étape 13, 1re partie)

- **Date** : 2026-12-11 10:53
- **Branche** : feature/15-CI

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, mise à jour de `PLAN.md` et `.claude/MEMORY.md`, rédaction de la fiche |
| devops | sonnet | création de `.github/workflows/ci.yml` (jobs `qualite` et `tests`), commandes rejouées en local dans le conteneur `php` sur une base vierge temporaire : OK |
| redacteur-docs | haiku | rédaction de `docs/devops/github-actions.md`, liens depuis `README.md` et `docs/devops/docker-setup.md` |
| verificateur | haiku | tests + lints + PHPStan + CS-Fixer + YAML du workflow : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `.github/workflows/ci.yml` — créé
- `docs/devops/github-actions.md` — créé
- `docs/devops/docker-setup.md` — modifié
- `README.md` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-11_10-53_CI-GitHub-Actions.md` — créé

## Résumé des changements

- Workflow `CI` déclenché sur `push` et `pull_request` (toutes branches), `concurrency` avec annulation, `permissions: contents: read`, actions épinglées en version majeure.
- Job `qualite` : PHP 8.5 (intl, pdo_mysql, gd, imagick, zip…), cache Composer, `composer install`, `lint:container`, `lint:twig templates/`, `lint:yaml config/`, `composer phpstan`, `composer cs-check` (sans base de données).
- Job `tests` : service `mariadb:11.4` éphémère (root, mot de passe jetable non secret), base `app_test`, `doctrine:database:create`, `doctrine:migrations:migrate -n --env=test`, `doctrine:schema:validate --env=test`, `php bin/phpunit`.
- Aucun secret GitHub requis ; `composer validate` volontairement absent (`name` / `description` manquent dans `composer.json`).
- Documentation de la CI et de sa reproduction en local.

## Raison

Étape 13 de `PLAN.md`, première partie : vérifier automatiquement chaque push et pull request avant d'enchaîner les lots ADR 0007 / 0008, faisable sans accès au VPS.

## Vérification

`verificateur` : **OK** — 335 tests (1458 assertions), lints container / Twig (38) / YAML (35) OK, `ci.yml` valide, PHPStan niveau 6 sans erreur, CS-Fixer 0 fichier à corriger. Le workflow n'a pas encore tourné sur GitHub : à confirmer au premier push.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire » (CI), « Décisions » (CI), « Points ouverts » (nombre de tests).

## Message de commit proposé

```
ci: ajouter le workflow GitHub Actions (lint, PHPStan, CS-Fixer, migrations, PHPUnit)
```
