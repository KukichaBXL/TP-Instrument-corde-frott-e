# Stack Docker de dev (étape 1)

- **Date** : 2026-11-30 16:04
- **Branche** : feature/02-docker

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, mise à jour de `PLAN.md` et `.claude/MEMORY.md`, rédaction de la fiche |
| devops | sonnet | Création de `compose.yaml` et `docker/` ; stack démarrée, 5 services up (database et mailer healthy) |
| verificateur | haiku | Vérification de la stack : OK (PHPUnit et lints Symfony sans objet, pas encore de squelette) |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `compose.yaml` — créé
- `docker/php/Dockerfile` — créé
- `docker/php/php.ini` — créé
- `docker/nginx/default.conf` — créé
- `PLAN.md` — modifié (cases de l'étape 1 cochées)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- `compose.yaml` (projet `tp-cordes-frottees`) : `nginx` (1.28-alpine, port 8000), `php` (image locale `php:8.5-fpm`), `database` (mariadb:11.4, volume `database_data`, healthcheck), `phpmyadmin` (5, port 8080), `mailer` (axllent/mailpit, port 8025, SMTP 1025 interne, healthcheck).
- `php` et `phpmyadmin` attendent `database` en `service_healthy`.
- Dockerfile PHP : extensions `intl`, `pdo_mysql`, `gd`, `imagick`, `zip`, OPcache via `mlocati/php-extension-installer` ; Composer copié depuis `composer:2` ; `git`, `unzip` ; utilisateur non-root `app` avec UID/GID `HOST_UID`/`HOST_GID` (1000 par défaut).
- `php.ini` : `upload_max_filesize` 10M, `post_max_size` 12M.
- Nginx : seul `index.php` est transmis à `php:9000` (autres `.php` en 404), `client_max_body_size` 12M, `/uploads/products/` servi directement (cache 7 jours) ; dépôt monté en lecture seule (évite un `public/` créé par root).
- Identifiants de base de dev par variables avec valeurs par défaut non sensibles ; `DATABASE_URL` et `MAILER_DSN=smtp://mailer:1025` injectés dans `php`.
- `.gitignore` inchangé (déjà conforme).

## Raison

Étape 1 de `PLAN.md` : disposer de la stack Docker de dev avant de générer le squelette Symfony (étape 2).

## Vérification

Verdict de `verificateur` : **OK** — `docker compose config -q` valide ; 5 services up, `database` et `mailer` healthy ; PHP 8.5.13 avec `intl`, `pdo_mysql`, `gd`, `imagick`, `zip`, OPcache ; Composer 2.11.3 ; HTTP 8000 → 404 (attendu sans Symfony), 8080 → 200, 8025 → 200. PHPUnit et lints Symfony non exécutables (pas encore de `bin/console`).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire » (stack Docker cochée), « Points ouverts » (épinglage Mailpit, healthchecks php/nginx, articulation `DATABASE_URL`/`MAILER_DSN` avec `.env`).

## Message de commit proposé

```
feat: ajouter la stack Docker de dev (nginx, php 8.5-fpm, MariaDB 11.4, phpMyAdmin, Mailpit)
```
