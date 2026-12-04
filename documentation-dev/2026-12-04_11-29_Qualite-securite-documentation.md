# Étape 12 — Qualité, sécurité et documentation

- **Date** : 2026-12-04 11:29
- **Branche** : feature/13-Qualité-sécurité-doc

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | Orchestration, démarrage de la stack, correction de la note `workflow:dump` dans `overview.md`, contrôle de l'isolation base dev / base de test, ajout de PHPStan et CS-Fixer au `verificateur`, fiche, mémoire, plan |
| redacteur-docs | haiku | `docs/architecture/overview.md` (diagramme Mermaid du workflow), `docs/devops/docker-setup.md`, liens dans le README — OK |
| testeur | sonnet | +75 tests (composants Live, catalogue, authentification, `findByCustomer`, garde 404 du paiement, modèle) ; 1 bug révélé (email vide à l'inscription → 500) — OK |
| auditeur-securite | opus | Audit complet : 0 critique, 2 hautes (H1 admin de démo, H2 stack dev non déployable), 3 moyennes, 4 basses ; `composer audit` sans vulnérabilité — OK |
| devops | sonnet | Ports dev sur `127.0.0.1`, en-têtes de sécurité nginx, `server_tokens off`, `expose_php = Off`, doc Docker — OK |
| dev-symfony | sonnet | Bug d'inscription corrigé, `trusted_hosts` / `trusted_proxies` / `trusted_headers` par env, `cookie_secure` en prod, loader Liip restreint aux uploads produits — OK |
| dev-symfony | sonnet | PHPStan niveau 6 (0 erreur, sans baseline, 4 `ignoreErrors` commentés) et PHP-CS-Fixer (`@Symfony` + risky), scripts Composer — OK |
| verificateur | haiku | Tests, lints, PHPStan, CS-Fixer, contrôles HTTP — OK |

**Échecs et reprises** : `redacteur-docs` a cru `vendor/` absent (le `testeur` lançait `composer install` en parallèle) ; note corrigée par la session principale après vérification de `workflow:dump`. Base de dev `app` trouvée vide en cours d'enchaînement (cause non établie ; les tests n'y touchent pas, vérifié) : migrations + fixtures rechargées par `devops` / `dev-symfony`. Échec transitoire de publication du port 8080 au premier `--force-recreate`, résolu par `docker compose up -d`.

## Fichier(s) modifié(s)

- `.env` — modifié
- `.gitignore` — modifié
- `README.md` — modifié
- `PLAN.md` — modifié
- `compose.yaml` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `.php-cs-fixer.dist.php` — créé
- `phpstan.dist.neon` — créé
- `.claude/agents/verificateur.md` — modifié
- `.claude/MEMORY.md` — modifié
- `config/packages/framework.yaml` — modifié
- `config/packages/liip_imagine.yaml` — modifié
- `docker/nginx/default.conf` — modifié
- `docker/php/php.ini` — modifié
- `docs/architecture/overview.md` — créé
- `docs/devops/docker-setup.md` — créé
- `src/Controller/Admin/OrderCrudController.php` — modifié
- `src/Controller/Admin/ProductCrudController.php` — modifié
- `src/Controller/Admin/UserCrudController.php` — modifié
- `src/Controller/CatalogueController.php` — modifié
- `src/Controller/RegistrationController.php` — modifié
- `src/Controller/SecurityController.php` — modifié
- `src/Entity/Order.php` — modifié
- `src/Form/RegistrationFormType.php` — modifié
- `src/Repository/UserRepository.php` — modifié
- `src/Twig/MoneyExtension.php` — modifié
- `templates/_partials/product_image.html.twig` — modifié
- `templates/order/show.html.twig` — modifié
- `tests/object-manager.php` — créé
- `tests/Controller/Admin/AdminCommandeTest.php` — modifié
- `tests/Controller/Admin/AdminProduitTest.php` — modifié
- `tests/Controller/AuthentificationTest.php` — créé
- `tests/Controller/CatalogueControllerTest.php` — créé
- `tests/Controller/FakePaymentControllerTest.php` — modifié
- `tests/Controller/FakePaymentGardeTest.php` — créé
- `tests/Entity/OrderItemProduitSupprimeTest.php` — créé
- `tests/Entity/OrderItemTest.php` — créé
- `tests/Entity/OrderTest.php` — créé
- `tests/Entity/UserTest.php` — créé
- `tests/Mailer/OrderConfirmationMailerTest.php` — modifié
- `tests/Repository/OrderRepositoryTest.php` — créé
- `tests/Service/CartServiceTest.php` — modifié
- `tests/Support/PanierTestTrait.php` — créé
- `tests/Twig/AddToCartButtonComponentTest.php` — créé
- `tests/Twig/CartCounterComponentTest.php` — créé
- `tests/Twig/CartLiveComponentTest.php` — créé

## Résumé des changements

- **Documentation** : vue d'ensemble de l'architecture (renvois aux ADR 0001 à 0005, diagramme du workflow vérifié par `workflow:dump`) et guide de l'environnement Docker.
- **Tests** : 154 → 229 tests (composants Live du panier, catalogue, authentification, `OrderRepository::findByCustomer`, garde 404 des routes factices, modèle `Order` / `OrderItem` / `User`, `ON DELETE SET NULL`).
- **Bug corrigé** : `POST /inscription` avec email vide → 500 ; désormais 422 (`empty_data` sur le champ email).
- **Sécurité (audit)** :
  - ancien M1 et nouveau M3 : `trusted_hosts` (`TRUSTED_HOSTS`, regex), `trusted_proxies` (`TRUSTED_PROXIES`), `trusted_headers` ; `Host: evil.example` → 400 ; `cookie_secure: true` sous `when@prod` ;
  - H2 (volet dev) : ports 8000 / 8080 / 8025 publiés sur `127.0.0.1` seulement ;
  - M2 : `X-Frame-Options DENY`, CSP `frame-ancestors 'none'`, `nosniff`, `Referrer-Policy` dans nginx ; `server_tokens off` ; `expose_php = Off` ;
  - B1 : `data_root` Liip restreint à `public/uploads/products` (templates adaptés).
- **Outillage** : PHPStan niveau 6 (extensions Symfony, Doctrine, PHPUnit) et PHP-CS-Fixer ; scripts `composer phpstan`, `cs-check`, `cs-fix` ; ajoutés au `verificateur`.
- Reportés à l'étape 13 : H1 (admin de démo), H2 volet préproduction (`compose.preprod.yaml`, `APP_ENV=prod`), M1 (secret), ancien M2 (passerelle factice), B2, B3, B4.

## Raison

Étape 12 de `PLAN.md` : fiabiliser le code (tests, analyse statique, style), auditer la sécurité et documenter avant la CI et la préproduction (étape 13).

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig` (17 fichiers), `lint:yaml` (33 fichiers) OK ; PHPUnit 229 tests, 712 assertions ; PHPStan « No errors » (87 fichiers) ; PHP-CS-Fixer 0 fichier sur 88 ; `127.0.0.1:8000` → 200, `Host: evil.example` → 400 ; `declare(strict_types=1)` présent dans les 14 fichiers PHP créés.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Décisions » (outillage qualité, sécurité HTTP), « Points ouverts » (audit étape 12, tests, PHP 8.2 dans `composer.json`).

## Message de commit proposé

```
feat: étape 12 — tests, audit de sécurité, PHPStan/CS-Fixer et documentation

- +75 tests (composants Live, catalogue, authentification, repository, modèle)
- corrige le 500 à l'inscription avec un email vide
- trusted_hosts/proxies par variables d'environnement, cookie sécurisé en prod
- ports dev sur 127.0.0.1, en-têtes de sécurité nginx, expose_php off
- loader Liip restreint aux images produits
- PHPStan niveau 6 et PHP-CS-Fixer (@Symfony), intégrés au verificateur
- docs/architecture/overview.md et docs/devops/docker-setup.md
```
