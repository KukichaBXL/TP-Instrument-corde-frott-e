# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

2026-12-02 09:38, branche `feature/03-symfony` : étape 2 terminée (Symfony 7.4.25 LTS webapp, `.env` relié à MariaDB et Mailpit, aucun secret versionnable ; `verificateur` OK). Prochaine étape : étape 3 (installation des bundles).

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [ ] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Famille d'instruments : **instruments à cordes frottées**, toute la famille (violon, violoncelle, …) (2026-11-30).
- Public cible : **passionnés de musique** (2026-11-30).
- Langue de la future traduction : **anglais** (2026-11-30).
## Points ouverts

- Image `axllent/mailpit:latest` non épinglée : figer une version pour des builds reproductibles.
- Pas de healthcheck sur `php` et `nginx` : non trivial (`nginx:alpine` sans `curl`, php-fpm à configurer), à confier à `devops`.
- `.env` reprend les valeurs par défaut de `compose.yaml` (`DATABASE_URL`, `MAILER_DSN`) : à garder synchronisés si `DB_USER` / `DB_PASSWORD` changent.
- `declare(strict_types=1)` absent de `config/reference.php` et `importmap.php`, réécrits en entier par Symfony : exception à valider (`architecte`).
- `extra.symfony.allow-contrib` à `false` : les recettes contrib (Vich, Liip, EasyAdmin, Foundry) de l'étape 3 pourraient demander de l'activer.

