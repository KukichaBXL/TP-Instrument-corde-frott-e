# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

2026-12-02 11:34, branche `feature/07-catalogue` : étape 6 terminée et cochée dans `PLAN.md` (catalogue public : layout, liste `/` et `/catalogue` filtrable par catégorie et paginée, fiche `/produit/{uuid}`, filtre Twig `|price`, miniatures Liip `product_thumb` / `product_detail` ; `verificateur` OK). Comptes de démo : `admin@exemple.test` / `client@exemple.test`, mot de passe `demo1234`. Prochaine étape : étape 7 (authentification).

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Famille d'instruments : **instruments à cordes frottées**, toute la famille (violon, violoncelle, …) (2026-11-30).
- Public cible : **passionnés de musique** (2026-11-30).
- Langue de la future traduction : **anglais** (2026-11-30).
- Modèle de données (ADR 0001) : catégorie = enum `App\Enum\InstrumentCategory` (pas d'entité `Category`) ; `Order.totalInCents` stocké, recalculé par `Order::addItem()` ; `OrderItem.product` nullable `ON DELETE SET NULL`, `OrderItem` sans setter et à id entier ; `Order.status` (`OrderStatus`) piloté par le `MethodMarkingStore` (support natif des enums), `setStatus()` `@internal` réservé au workflow ; `Order.customer` en `RESTRICT` (2026-12-02).
- UUID stockés en `BINARY(16)` (comportement par défaut du `UuidType` avec DBAL 4), pas de type natif `UUID` MariaDB (2026-12-02).
## Points ouverts

- Image `axllent/mailpit:latest` non épinglée : figer une version pour des builds reproductibles.
- Pas de healthcheck sur `php` et `nginx` : non trivial (`nginx:alpine` sans `curl`, php-fpm à configurer), à confier à `devops`.
- `.env` reprend les valeurs par défaut de `compose.yaml` (`DATABASE_URL`, `MAILER_DSN`) : à garder synchronisés si `DB_USER` / `DB_PASSWORD` changent.
- `declare(strict_types=1)` absent de `config/reference.php`, `importmap.php` et `config/bundles.php`, réécrits par Symfony / Flex : exception à valider (`architecte`).
- Aucun test PHPUnit : la suite passe à vide.
- `composer validate` : `name` et `description` manquent dans `composer.json`.
- Modèle de données (détail : `docs/architecture/database-schema.md`) : pas d'adresse de livraison (à prévoir au checkout, étape 9) ; `Order.customer` en `RESTRICT` bloque la suppression d'un compte (RGPD) ; Vich supprime l'ancien fichier image, ce qui peut casser `OrderItem.productImage` ; pas de taxes / frais de port / devise ; pas de `Product.isActive`.
- Unicité `(order_id, product_id)` sur `order_item` : le panier / checkout (étapes 8-9) doit fusionner les quantités avant `Order::addItem()`.
- Données de démo : `OrderFactory::withStatut()` appelle `Order::setStatus()` faute de workflow `order_process` ; à remplacer par `WorkflowInterface::apply()` à l'étape 9.
- Données de démo : 6 images seulement (une par catégorie), partagées entre produits ; `AppStory` référence les produits par index de `ProductFactory::catalogue()`.
- Tests unitaires du modèle proposés par `architecte` (total, snapshot, `ROLE_USER`, `updatedAt`, statut initial, `SET NULL`) : à confier à `testeur`.
- Catalogue (étape 6) : `/` et `/catalogue` servent le même contenu sans redirection ; `?page` invalide → 404 ; titre pluriel `category.label ~ 's'` naïf et chaînes non traduisibles (à reprendre avec la traduction) ; cache Liip possiblement périmé après remplacement d'une image Vich (à gérer côté admin, étape 11) ; aucun test fonctionnel du catalogue (à confier à `testeur`).

