# Intégration continue GitHub Actions

Pipeline défini par `.github/workflows/ci.yml`. Il vérifie chaque push et chaque pull request : lint, analyse statique, migrations jouées sur une base éphémère, tests PHPUnit. **Il ne déploie rien** : la mise en ligne en préproduction (VPS) fera l'objet d'un autre workflow.

Voir aussi : [environnement Docker de dev](docker-setup.md) (mêmes commandes, exécutées ici dans le runner au lieu du conteneur `php`).

## Objectif

Détecter tôt, sur chaque branche, ce que le dev local ne garantit pas toujours :

- un conteneur de services, des templates Twig ou des fichiers YAML invalides ;
- des erreurs détectées par PHPStan ou un écart de style détecté par PHP-CS-Fixer ;
- des migrations qui ne se jouent pas sur une base vide, ou un schéma qui ne correspond plus au mapping Doctrine ;
- des tests PHPUnit en échec.

## Déclencheurs et concurrence

```yaml
on:
  push:
  pull_request:
```

- Le workflow se lance sur **tous les push** (toutes les branches) et sur **toutes les pull requests**, sans filtre de branche ni de chemin.
- Un push sur une branche ouverte en PR déclenche donc **deux exécutions** (événement `push` et événement `pull_request`, dont les groupes de concurrence diffèrent).
- `concurrency` : groupe `ci-<nom du workflow>-<ref>`, avec `cancel-in-progress: true`. Un nouveau push sur la même branche annule l'exécution en cours.
- `permissions: contents: read` : le jeton GitHub du job ne peut pas écrire dans le dépôt.

Variables communes (bloc `env` du workflow) : `PHP_VERSION: '8.5'` et la liste des extensions `intl, pdo_mysql, gd, imagick, zip, ctype, iconv` (alignée sur `docker/php/Dockerfile`, sans `opcache`, inutile en CI).

## Les deux jobs

Les deux jobs tournent sur `ubuntu-latest` en parallèle (pas de dépendance entre eux). Chacun installe PHP 8.5 avec `shivammathur/setup-php@v2` (Composer v2, sans couverture de code), restaure un cache `~/.composer/cache` indexé sur `composer.lock`, puis lance `composer install`. Cette installation déclenche les scripts automatiques de `composer.json`, dont `importmap:install` (AssetMapper), qui peut nécessiter le réseau.

### Job `qualite` — Lint et analyse statique (15 min max)

| Étape | Commande | Rôle |
|---|---|---|
| Installation | `composer install --no-interaction --no-progress --prefer-dist` | Dépendances |
| Lint du conteneur | `php bin/console lint:container` | Services et injection de dépendances |
| Lint Twig | `php bin/console lint:twig templates/` | Syntaxe des templates |
| Lint YAML | `php bin/console lint:yaml config/` | Syntaxe de la configuration |
| PHPStan | `composer phpstan -- --no-progress` | `phpstan analyse --memory-limit=1G` (`phpstan.dist.neon`) |
| PHP-CS-Fixer | `composer cs-check` | `php-cs-fixer fix --dry-run --diff` : **vérification seule**, rien n'est modifié |

Ce job n'a pas de base de données. Il définit une `DATABASE_URL` factice (`mysql://app:app@127.0.0.1:3306/app?serverVersion=11.4.0-MariaDB&charset=utf8mb4`) : le conteneur est compilé sans connexion réelle.

### Job `tests` — Migrations et tests PHPUnit (20 min max)

Ce job démarre un **service MariaDB 11.4 éphémère** (`mariadb:11.4`, port 3306 publié sur le runner, healthcheck `healthcheck.sh --connect --innodb_initialized`). Son mot de passe root, `ci_root_password`, est écrit en clair dans le workflow : c'est une valeur **jetable**, sans accès hors du runner, et ce n'est pas un secret GitHub.

Étapes, dans l'ordre :

1. Installation PHP et `composer install` (comme ci-dessus).
2. `mkdir -p public/uploads/products public/media/cache var` : dossiers d'écriture pour les uploads Vich et le cache Liip.
3. `php bin/console doctrine:database:create --if-not-exists --env=test`.
4. `php bin/console doctrine:migrations:migrate -n --env=test`.
5. `php bin/console doctrine:schema:validate --env=test` : le schéma migré doit correspondre au mapping.
6. `php bin/phpunit`.

Points à connaître :

- `DATABASE_URL` utilise `root` ; l'utilisateur `app` et le script `docker/mariadb/init-test-db.sh` ne sont pas nécessaires en CI.
- Doctrine ajoute le suffixe `_test` en environnement `test` (`config/packages/doctrine.yaml`) : la base utilisée est donc **`app_test`**.
- `MAILER_DSN=null://null` est forcé par `phpunit.dist.xml` : aucun email de test ne part.
- `APP_SECRET` de test vient de `.env.test` (valeur non secrète). Aucun secret GitHub n'est requis.

## Aucun secret requis

Le workflow ne lit aucun `secrets.*`. Il ne reçoit ni clé de déploiement, ni `APP_SECRET` de production, ni identifiant de service externe. Toute valeur sensible future (clé SSH du VPS, secrets de préproduction) devra être ajoutée dans les secrets GitHub du dépôt ou de l'environnement, jamais dans `ci.yml`.

## Reproduire en local

Les commandes s'exécutent dans le conteneur `php` (stack démarrée avec `docker compose up -d --build`) :

```bash
# Qualité (job « qualite »)
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/
docker compose exec php composer phpstan
docker compose exec php composer cs-check

# Tests (job « tests »)
docker compose exec php php bin/console doctrine:database:create --if-not-exists --env=test
docker compose exec php php bin/console doctrine:migrations:migrate -n --env=test
docker compose exec php php bin/console doctrine:schema:validate --env=test
docker compose exec php php bin/phpunit
```

Dans un terminal sans TTY, ajouter `-T` à `docker compose exec`. Pour corriger le style plutôt que le vérifier : `docker compose exec php composer cs-fix`.

La base de test locale doit avoir les droits accordés par `docker/mariadb/init-test-db.sh` (voir [docker-setup.md](docker-setup.md#base-de-test)). Sur un volume existant, le script se relance à la main.

## Lire un échec

1. Ouvrir l'onglet **Actions** du dépôt GitHub, puis l'exécution concernée (le nom de la branche et le SHA sont affichés).
2. Repérer le job (`Lint et analyse statique` ou `Migrations et tests PHPUnit`) puis l'étape rouge.
3. Reproduire l'étape en local avec la commande correspondante (tableau ci-dessus).

Cas fréquents :

- **`cs-check` en échec** : le code n'est pas conforme ; lancer `composer cs-fix` puis relire le diff.
- **PHPStan** : l'erreur indique fichier et ligne ; `phpstan.dist.neon` ne contient aucune baseline.
- **`doctrine:schema:validate`** : une entité a été modifiée sans migration (ou l'inverse). Générer la migration avec `make:migration`, ne pas utiliser `doctrine:schema:update --force`.
- **Tests** : l'étape `PHPUnit` affiche le test en échec ; le job `tests` attend le service MariaDB (healthcheck), un délai d'attente à ce stade relève de l'infrastructure, pas du code.
- **Exécution annulée** : un push plus récent sur la même branche a remplacé celle-ci (concurrence), ce n'est pas une erreur.

## Limites

- **Pipeline non encore exécuté sur GitHub** au moment de la rédaction : la première exécution réelle reste à vérifier.
- `composer install` lance `importmap:install` (réseau requis) ; les extensions PHP, dont `imagick`, sont installées par `setup-php` sur le runner.
- **Pas de cache `vendor/`** : seul `~/.composer/cache` est restauré, `composer install` reste donc complet à chaque exécution.
- **Actions épinglées en version majeure** (`actions/checkout@v4`, `actions/cache@v4`, `shivammathur/setup-php@v2`), pas par SHA de commit.
- **`composer validate` absent** : `name` et `description` manquent dans `composer.json`.
- **Pas de test de concurrence réelle** (deux processus) dans la suite PHPUnit.
- **Doublons de déclencheurs** sur les branches ouvertes en PR (cf. plus haut).
- **Aucun déploiement** : la préproduction (VPS) est à venir. Ses prérequis figurent dans l'audit de l'étape 12 : ne jamais charger `AppStory` en préproduction (compte admin de démo), fichier `compose.preprod` séparé, `APP_SECRET` fourni par l'environnement, `TRUSTED_HOSTS` / `TRUSTED_PROXIES` renseignés.
