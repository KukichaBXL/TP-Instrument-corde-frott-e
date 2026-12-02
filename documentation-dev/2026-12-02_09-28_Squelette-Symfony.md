# Squelette Symfony 7.4 LTS (étape 2)

- **Date** : 2026-12-02 09:28
- **Branche** : feature/03-symfony

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, contrôle de `.env` et de `ImportMapConfigReader`, mise à jour de `PLAN.md` et `.claude/MEMORY.md`, rédaction de la fiche |
| dev-symfony | sonnet | Squelette `symfony/skeleton:7.4.*` + `webapp` dans le conteneur `php` (v7.4.25), `.env` / `.env.local`, `.gitignore` ; site et base vérifiés |
| verificateur | haiku | Lints et PHPUnit OK, HTTP 8000 → 404 de bienvenue ; KO : `declare(strict_types=1)` absent de 6 fichiers générés |
| dev-symfony | sonnet | Ajout de `declare(strict_types=1)` dans 5 fichiers ; `config/reference.php` laissé tel quel (auto-généré) |
| verificateur | haiku | Lints, PHPUnit et HTTP OK ; ÉCHEC sur `importmap.php` sans `strict_types` |
| session principale | opus | Relecture de conformité à l'étape 2 : `APP_SECRET` vidé dans `.env.dev` (secret versionnable), retrait des décisions ajoutées à tort dans `.claude/MEMORY.md` |
| verificateur | haiku | Vérification finale : OK |

**Échecs et reprises** :
- Premier passage de `verificateur` KO sur `strict_types` : renvoi à `dev-symfony`.
- Second passage en ÉCHEC sur `importmap.php` : la session principale a vérifié que `ImportMapConfigReader::writeEntries()` réécrit entièrement ce fichier à chaque `importmap:require` / `importmap:remove`, donc même cas que `config/reference.php`.
- Relecture sur demande de l'utilisateur : `.env.dev` contenait un `APP_SECRET` généré par la recette Symfony, qui aurait été commité (contraire à l'étape 2). Valeur vidée ; la clé reste dans `.env.local`. Troisième passage de `verificateur` avec les deux exceptions `strict_types` : OK.
- Côté `dev-symfony` : stack Docker arrêtée, relancée avec `docker compose up -d --build` ; `python3` absent, éditions faites avec `sed`.

## Fichier(s) modifié(s)

- `.gitignore` — modifié (`/assets/vendor/`, `/config/secrets/prod/prod.decrypt.private.php`)
- `.editorconfig` — créé
- `.env` — créé
- `.env.dev` — créé (`APP_SECRET` vide)
- `.env.test` — créé
- `composer.json` — créé (`extra.symfony.docker: false`)
- `composer.lock` — créé
- `symfony.lock` — créé
- `importmap.php` — créé
- `phpunit.dist.xml` — créé
- `assets/app.js` — créé
- `assets/controllers.json` — créé
- `assets/controllers/csrf_protection_controller.js` — créé
- `assets/controllers/hello_controller.js` — créé
- `assets/stimulus_bootstrap.js` — créé
- `assets/styles/app.css` — créé
- `bin/console` — créé
- `bin/phpunit` — créé
- `config/bundles.php` — créé
- `config/packages/asset_mapper.yaml` — créé
- `config/packages/cache.yaml` — créé
- `config/packages/csrf.yaml` — créé
- `config/packages/debug.yaml` — créé
- `config/packages/doctrine.yaml` — créé
- `config/packages/doctrine_migrations.yaml` — créé
- `config/packages/framework.yaml` — créé
- `config/packages/mailer.yaml` — créé
- `config/packages/messenger.yaml` — créé
- `config/packages/monolog.yaml` — créé
- `config/packages/notifier.yaml` — créé
- `config/packages/property_info.yaml` — créé
- `config/packages/routing.yaml` — créé
- `config/packages/security.yaml` — créé
- `config/packages/translation.yaml` — créé
- `config/packages/twig.yaml` — créé
- `config/packages/ux_turbo.yaml` — créé
- `config/packages/validator.yaml` — créé
- `config/packages/web_profiler.yaml` — créé
- `config/preload.php` — créé
- `config/reference.php` — créé
- `config/routes.yaml` — créé
- `config/routes/framework.yaml` — créé
- `config/routes/security.yaml` — créé
- `config/routes/web_profiler.yaml` — créé
- `config/services.yaml` — créé
- `migrations/.gitignore` — créé
- `public/index.php` — créé
- `src/Controller/.gitignore` — créé
- `src/Entity/.gitignore` — créé
- `src/Repository/.gitignore` — créé
- `src/Kernel.php` — créé
- `templates/base.html.twig` — créé
- `tests/bootstrap.php` — créé
- `translations/.gitignore` — créé
- `PLAN.md` — modifié (cases de l'étape 2 cochées)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Symfony 7.4.25 LTS installé dans le conteneur `php` (`create-project` dans `/tmp`, copie sans écraser l'existant, puis `composer require webapp`). La recette Docker de Flex est désactivée (`extra.symfony.docker: false`) : `compose.yaml` et `docker/` sont intacts.
- `.env` : `DATABASE_URL` (MariaDB 11.4, mêmes valeurs que `compose.yaml`) et `MAILER_DSN=smtp://mailer:1025`, sans secret ; `APP_SECRET` vide dans `.env` et `.env.dev`. `.env.local` (non versionné) ne contient que `APP_SECRET`. `.env.test` garde la valeur fixe de test de la recette Symfony.
- `declare(strict_types=1);` ajouté dans `src/Kernel.php`, `config/bundles.php`, `config/preload.php`, `public/index.php` et `tests/bootstrap.php`.
- `config/reference.php` et `importmap.php`, réécrits en entier par Symfony, restent sans `strict_types` : exception à valider (point ouvert).

## Raison

Étape 2 de `PLAN.md` : disposer du socle Symfony 7.4 LTS relié à MariaDB et Mailpit avant d'installer les bundles (étape 3).

## Vérification

Verdict de `verificateur` : **OK** (troisième passage, exceptions `strict_types` sur `config/reference.php` et `importmap.php`). `cache:clear`, `lint:container`, `lint:twig`, `lint:yaml` OK ; PHPUnit 13.4.8 « No tests executed » (aucun test encore) ; `http://localhost:8000` → 404 « Welcome to Symfony! » ; `dbal:run-sql "SELECT VERSION()"` → 11.4.14-MariaDB ; droits de `var/` corrects (uid 1000) ; `APP_SECRET` défini en dev via `.env.local`, ignoré par git.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire » (squelette coché), « Points ouverts » (healthchecks précisés, synchronisation `.env` / `compose.yaml`, exception `strict_types` à valider, `allow-contrib`).

## Message de commit proposé

```
feat: ajouter le squelette Symfony 7.4 LTS (webapp) et configurer .env pour MariaDB et Mailpit
```
