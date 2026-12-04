# Vue d'ensemble de l'architecture

Boutique factice d'instruments à cordes frottées (sandbox et démonstrateur technique), construite avec Symfony 7.4 LTS.
Le paiement, l'envoi d'emails et les stocks sont simulés, mais le code suit les règles de production : transactions ACID, montants entiers, workflow explicite.

Documents liés :

- [Schéma de la base de données](database-schema.md)
- [Décisions d'architecture (ADR)](decisions/) : [0001 modèle de données](decisions/0001-modele-de-donnees.md), [0002 panier](decisions/0002-panier.md), [0003 commande et workflow](decisions/0003-commande-workflow.md), [0004 paiement factice](decisions/0004-paiement-factice.md), [0005 back-office](decisions/0005-back-office.md)
- [Environnement Docker](../devops/docker-setup.md)

## Stack

| Domaine | Choix (vérifié dans `composer.json`, `config/`) |
|---|---|
| Langage | PHP 8.5 dans l'image Docker (`docker/php/Dockerfile`, `php:8.5-fpm`) ; `composer.json` exige `>=8.2` |
| Framework | Symfony `7.4.*` (`framework-bundle`, `workflow`) |
| ORM | Doctrine ORM `^3.8`, DBAL 4, migrations (`doctrine/doctrine-migrations-bundle`) |
| Base de données | MariaDB 11.4 (`serverVersion=11.4.0-MariaDB`) |
| Front | Twig, AssetMapper, Symfony UX (`ux-twig-component`, `ux-live-component`, `ux-turbo` en `^3.8`) |
| Images | VichUploaderBundle `^3.0` (stockage), LiipImagineBundle `^2.19` (miniatures, driver `gd`) |
| Back-office | EasyAdminBundle `^5` |
| Données de démo | `doctrine/doctrine-fixtures-bundle` `^4.3` + `zenstruck/foundry` `^2.17` (dev) |
| Emails | Symfony Mailer, SMTP vers Mailpit en dev (`MAILER_DSN`) |

## Découpage du code (`src/`)

| Dossier | Rôle |
|---|---|
| `Entity/` | `User`, `Product`, `Order`, `OrderItem` (mapping par attributs). Identifiants UUIDv7, sauf `OrderItem` (entier). |
| `Enum/` | `OrderStatus` (places du workflow), `InstrumentCategory` (catégorie de produit). |
| `Repository/` | Requêtes Doctrine. `ProductRepository::lockByIds()` pose les verrous pessimistes au paiement. |
| `Service/` | Logique métier : `CartService` (panier en session), `CheckoutService` (création de commande), `AdminOrderTransitioner` (transitions du back-office), `UserRegistration`. |
| `Payment/` | `PaymentGatewayInterface` (contrat), `FakePaymentGateway` (implémentation active, alias dans `config/services.yaml`), `PaymentResultHandler` (interprétation commune des résultats), `PaymentResult` et `PaymentOutcome`. |
| `EventSubscriber/` | `OrderPaidSubscriber` : sur `workflow.order_process.completed.pay`, décrémente le stock et programme l'email. |
| `Mailer/` | `OrderConfirmationMailer` : planifie l'email, l'envoie après commit, le abandonne en cas d'échec. |
| `Security/Voter/` | `OrderVoter` : accès à une commande, réservé à son propriétaire (le back-office passe par `ROLE_ADMIN`). |
| `Controller/` | Contrôleurs « maigres » : catalogue, panier, checkout, paiement, commandes, inscription, connexion. |
| `Controller/Admin/` | Dashboard, CRUD EasyAdmin (`Product`, `User`, `Order`) et `OrderTransitionController` (transitions `ship`, `cancel`, `refund`). Tout est en `#[IsGranted('ROLE_ADMIN')]`. |
| `Twig/Components/` | Composants Live : `CartLiveComponent`, `AddToCartButtonComponent`, `CartCounterComponent`. |
| `Twig/MoneyExtension.php` | Affichage des montants en centimes. |
| `Dto/` | Objets de transfert du panier (`Cart`, `CartLine`) et de recherche catalogue (`ProductListQuery`). |
| `Exception/` | `CheckoutException` (panier vide ou ajusté). |
| `Factory/`, `Story/`, `DataFixtures/` | Données de démo (Foundry). |

## Modèle de données

Voir [database-schema.md](database-schema.md) pour les tables, colonnes et index, et [ADR 0001](decisions/0001-modele-de-donnees.md) pour les choix.

```
User 1 ──── * Order 1 ──── * OrderItem * ──── 0..1 Product
```

## Règles clés

- **Identifiants** : UUIDv7 pour `Product`, `Order` et `User`, stockés en `BINARY(16)` (type Doctrine `uuid`).
- **Montants** : tous les prix, totaux et stocks sont des entiers en centimes (`priceInCents`, `totalInCents`, `unitPriceInCents`). Aucun `float`.
- **Snapshot** : `OrderItem` copie `productName`, `productImage` et `unitPriceInCents` au moment de l'achat. Le lien `product` peut devenir `NULL` si le produit est supprimé (`ON DELETE SET NULL`).
- **Statut de commande** : jamais de `setStatus()` direct. Le statut change par le workflow `order_process`. `Order::setStatus()` est `@internal` et réservé au marking store. Un test d'architecture (`tests/Architecture/NoDirectSetStatusTest.php`) interdit tout autre appel.
- **Images** : seul le nom de fichier est stocké (`imageFilename`, `VARCHAR`). Les fichiers vivent dans `public/uploads/products/`, servis par Nginx.
- **Paiement** : le code appelle l'interface `PaymentGatewayInterface`, jamais la passerelle factice directement. Un passage à Stripe se fait dans `config/services.yaml`.

## Workflow `order_process`

Configuration : `config/packages/workflow.yaml` (`state_machine`, marking store `method` sur la propriété `status`, état initial `cart`).

```mermaid
stateDiagram-v2
    [*] --> cart
    cart --> pending_payment : checkout
    pending_payment --> paid : pay
    paid --> shipped : ship
    cart --> cancelled : cancel
    pending_payment --> cancelled : cancel
    paid --> refunded : refund
    shipped --> refunded : refund
```

Ce diagramme est dérivé de `config/packages/workflow.yaml` et vérifié avec `workflow:dump` (graphe DOT) :

```bash
docker compose exec php php bin/console workflow:dump order_process
```

Points d'attention :

- `pay` n'a qu'une source (`pending_payment`) : un échec de paiement ne déclenche aucune transition.
- `pay` n'est pas exposé dans le back-office.
- `refund` ne remet pas le stock en place et n'appelle pas la passerelle (aucun effet hors statut).

## Flux principaux

### Achat

```
Catalogue (/, /catalogue, /produit/{id})
  └─ AddToCartButtonComponent (Live) ──► CartService : session cart = [uuid => quantité]
       └─ CartLiveComponent (Live) : quantités, retrait, sous-total calculé côté serveur
            └─ /commande  CheckoutService::placeOrder()
                 • panier vide ou ajusté → CheckoutException (rien n'est écrit)
                 • transaction : Order créée, transition checkout (cart → pending_payment)
                 • panier vidé après commit
                 • aucun décrément de stock à ce stade
                  └─ /paiement/{id}  PaymentController ─► FakePaymentGateway::createPaymentUrl()
                       └─ /paiement-factice/{id}  (3 boutons : succès, échec, abandon)
                            └─ PaymentResultHandler::handle()   [transaction]
                                 • verrou PESSIMISTIC_WRITE sur la commande (anti-rejeu)
                                 • verrou sur les produits, triés par id
                                 • stock insuffisant ou produit supprimé → refus, commande inchangée
                                 • succès → transition pay (pending_payment → paid)
                                 • échec → aucune transition
                                 • abandon → transition cancel
                                    └─ événement completed.pay → OrderPaidSubscriber
                                         • Product::decreaseStock() dans la transaction
                                         • email planifié
                                    └─ après commit : OrderConfirmationMailer::sendScheduled()
```

Les contrôles de stock au checkout sont indicatifs : la garantie est donnée au paiement, sous verrou.

### Compte client

`/inscription`, `/connexion`, `/deconnexion` (POST, CSRF). Le panier anonyme est conservé à la connexion et vidé à la déconnexion (ADR 0002). `/commande`, `/paiement/*` et `/mes-commandes/*` exigent `ROLE_USER` (`config/packages/security.yaml`). `/mes-commandes/{id}` passe par `OrderVoter`.

### Back-office (EasyAdmin)

- `/admin` : réservé à `ROLE_ADMIN` (`role_hierarchy` : `ROLE_ADMIN` inclut `ROLE_USER`). Le tableau de bord redirige vers les commandes.
- CRUD `Product` (complet), `User` (lecture, édition des rôles uniquement), `Order` (lecture seule).
- Transitions `ship`, `cancel`, `refund` : `POST /admin/transitions-commande/{id}/{transition}`, protégé par un jeton CSRF. Passe par `AdminOrderTransitioner::apply()` (liste blanche, transaction, verrou).

Détail : [ADR 0005](decisions/0005-back-office.md).

## Tests

- Suite PHPUnit dans `tests/` (Architecture, Controller, Entity, EventSubscriber, Fixtures, Mailer, Payment, Security, Service, Workflow).
- Base de test `app_test` (suffixe `_test` configuré dans `config/packages/doctrine.yaml`).
- `MAILER_DSN=null://null` forcé dans `phpunit.dist.xml`.

```bash
docker compose exec php php bin/phpunit
docker compose exec php php bin/phpunit tests/Service/CartServiceTest.php
```

## Points ouverts

- Pas de taxes, frais de port, adresse de livraison ni devise.
- Pas d'expiration des commandes `pending_payment`.
- Stock non réservé entre le checkout et le paiement.
- Passerelle factice active dans tous les environnements : à désactiver avant toute préproduction exposée (audit étape 10, M2).
- Blocage de l'en-tête `Host` (audit étape 10, M1) : `framework.trusted_hosts` non configuré.
- Suppression de compte bloquée par `Order.customer` en `RESTRICT`.
- Famille d'instruments : **instruments à cordes frottées** (choix acté).
