# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

2026-12-03 11:22, branche `feature/10-Commande-workflow` : étape 9 terminée et cochée dans `PLAN.md` (workflow `order_process`, `CheckoutService` en transaction, `/commande`, `/mes-commandes`, `OrderVoter`, fixtures via transitions, ADR 0003 ; base de test `app_test` opérationnelle ; 73 tests OK ; `verificateur` OK). Comptes de démo : `admin@exemple.test` / `client@exemple.test`, mot de passe `demo1234`. Prochaine étape : étape 10 (paiement factice).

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
- Workflow `order_process` (ADR 0003) : `state_machine`, marking store `method` sur `status` (enum native), transitions `checkout` (cart→pending_payment), `pay`, `ship`, `cancel` (cart|pending_payment), `refund` (paid|shipped) ; échec de paiement = aucune transition (2026-12-03).
- Checkout (ADR 0003) : `CheckoutService::placeOrder(User)` ; panier vide ou ajusté → refus avant transaction ; `Order` créée et passée en `pending_payment` dans le même `wrapInTransaction` (jamais persistée en `cart`) ; panier vidé après commit ; aucun verrou ni décrément de stock au checkout (garantie au paiement, étape 10) (2026-12-03).
- Commande (ADR 0003) : adresse de livraison reportée ; routes `/commande` (GET/POST, CSRF `checkout`), `/mes-commandes`, `/mes-commandes/{id}` (`OrderVoter`, 403) ; fixtures via transitions avec contexte `fixtures` ; test d'architecture interdisant `->setStatus(` hors `Order` (2026-12-03).
- Panier (ADR 0002) : ouvert aux anonymes, conservé à la connexion par la migration de session, vidé à la déconnexion ; session `cart` = `[uuidRfc4122 => int]`, rien d'autre (2026-12-03).
- Panier (ADR 0002) : quantité 1 à `min(stock, 10)`, cumul à l'ajout, plafonnement à l'écriture et à la lecture ; `getCart()` retire UUID invalides, produits supprimés ou en rupture et signale `adjusted` ; produits chargés en une requête (`ProductRepository::findIndexedByIds`, UUID en binaire) (2026-12-03).
- Panier (ADR 0002) : `CartLiveComponent` sans `LiveProp` (état = session, montants jamais côté client), boutons −/+/retirer/vider ; `AddToCartButtonComponent` (`Product` non modifiable + `quantity` modifiable bornée) sur la fiche seulement ; compteur d'en-tête `CartCounterComponent` via `emit('cart:updated')` / `#[LiveListener]` ; CSRF Live = protection native UX 3.x par en-têtes, aucun changement à `csrf.yaml` (2026-12-03).
## Points ouverts

- Image `axllent/mailpit:latest` non épinglée : figer une version pour des builds reproductibles.
- Pas de healthcheck sur `php` et `nginx` : non trivial (`nginx:alpine` sans `curl`, php-fpm à configurer), à confier à `devops`.
- `.env` reprend les valeurs par défaut de `compose.yaml` (`DATABASE_URL`, `MAILER_DSN`) : à garder synchronisés si `DB_USER` / `DB_PASSWORD` changent.
- `declare(strict_types=1)` absent de `config/reference.php`, `importmap.php` et `config/bundles.php`, réécrits par Symfony / Flex : exception à valider (`architecte`).
- Tests : 73 tests (panier, workflow, checkout, commandes, voter, fixtures). Toujours sans test : composants Live du panier, catalogue, authentification, `findByCustomer` isolé. Tests de commande dépendants du format `|price`.
- `composer validate` : `name` et `description` manquent dans `composer.json`.
- Modèle de données (détail : `docs/architecture/database-schema.md`) : pas d'adresse de livraison (à prévoir au checkout, étape 9) ; `Order.customer` en `RESTRICT` bloque la suppression d'un compte (RGPD) ; Vich supprime l'ancien fichier image, ce qui peut casser `OrderItem.productImage` ; pas de taxes / frais de port / devise ; pas de `Product.isActive`.
- Données de démo : 6 images seulement (une par catégorie), partagées entre produits ; `AppStory` référence les produits par index de `ProductFactory::catalogue()`.
- Tests unitaires du modèle proposés par `architecte` (total, snapshot, `ROLE_USER`, `updatedAt`, statut initial, `SET NULL`) : à confier à `testeur`.
- Catalogue (étape 6) : `/` et `/catalogue` servent le même contenu sans redirection ; `?page` invalide → 404 ; titre pluriel `category.label ~ 's'` naïf et chaînes non traduisibles (à reprendre avec la traduction) ; cache Liip possiblement périmé après remplacement d'une image Vich (à gérer côté admin, étape 11) ; aucun test fonctionnel du catalogue (à confier à `testeur`).
- Authentification (audit étape 7, points bas à traiter plus tard) : énumération des comptes par temps de réponse (hachage factice si utilisateur inconnu) et par le message d'unicité à l'inscription (compromis accepté ?) ; mot de passe de 8 espaces accepté (`PasswordStrength` / `NotCompromisedPassword`) ; inscription sans limitation de débit ni vérification d'email (avant préproduction) ; double inscription simultanée → 500 (intercepter `UniqueConstraintViolationException`) ; email non normalisé en minuscules ; préproduction en HTTPS obligatoire ; `#[IsGranted('ROLE_ADMIN')]` sur le `DashboardController` (étape 11) et revérifier la redirection de `/admin` vers `/connexion` ; message de blocage détecté via la clé anglaise de Symfony ; compteur de tentatives remis à zéro par `cache:clear` ; aucun test fonctionnel de l'authentification (à confier à `testeur`).
- Panier (étape 8) : stock non réservé (vérif. au checkout, décrément au paiement) ; actions `increment` / `decrement` / `remove` / `clear` vérifiées à la main en requête Live le 2026-12-03, sans test automatisé ; libellés en dur.
- Base de test : droits accordés par `docker/mariadb/init-test-db.sh` (auto sur volume vide ; sur volume existant, à lancer à la main, cf. README) ; la CI devra faire de même. `APP_SECRET` vide dans `.env` : préproduction / production doivent le fournir par variable d'environnement.
- Commande (étape 9) : jeton CSRF invalide sur `POST /commande` → 302 vers `/connexion` (l'`InvalidCsrfTokenException` est traitée comme une erreur d'authentification) au lieu d'un 403, sans commande créée ; adresse de livraison toujours absente ; stock « survendable » entre checkout et paiement (garantie au paiement, étape 10 : verrou `PESSIMISTIC_WRITE`) ; après checkout, redirection vers `app_order_show` en attendant `app_payment_start` (étape 10) ; le subscriber de `completed.pay` devra ignorer l'email quand le contexte contient `fixtures` (le stock des fixtures sera décrémenté).
