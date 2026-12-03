# Paiement factice (étape 10)

- **Date** : 2026-12-03 11:53
- **Branche** : feature/11-PaiementFactice

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration ; correctif `phpunit.dist.xml` (emails de test envoyés à Mailpit) ; rédaction de la fiche ; mise à jour de `MEMORY.md` et `PLAN.md` |
| architecte | opus | ADR 0004 (passerelle, handler transactionnel avec verrous, subscriber `completed.pay`, email après commit, envoi synchrone) + 4 décisions dans `MEMORY.md` |
| dev-symfony | sonnet | Implémentation conforme à l'ADR, sans écart ; 3 scénarios, rejeu et 403 vérifiés avec curl et dans Mailpit ; une assertion de `CheckoutControllerTest` adaptée à la nouvelle redirection |
| testeur | sonnet | 37 tests ajoutés, 110 au total (360 assertions), OK ; aucun bug trouvé |
| auditeur-securite | opus | Audit : 0 critique, 0 haute, 2 moyennes (avant la préproduction), 3 basses, 6 infos ; rien de bloquant pour le commit |
| verificateur | haiku | OK : tests, lints, workflow, schéma, routes, subscriber, conventions, redirections |

**Échecs et reprises** : aucun. Après le passage de `verificateur`, 9 emails de test ont été trouvés dans Mailpit. Cause : la variable `MAILER_DSN` définie par `compose.yaml` l'emporte sur `.env.test`. La session principale a corrigé `phpunit.dist.xml`. Après relance : 110 tests OK et 0 email dans Mailpit.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0004-paiement-factice.md` — créé
- `src/Payment/PaymentGatewayInterface.php` — créé
- `src/Payment/FakePaymentGateway.php` — créé
- `src/Payment/PaymentResult.php` — créé
- `src/Payment/PaymentOutcome.php` — créé
- `src/Payment/PaymentResultHandler.php` — créé
- `src/EventSubscriber/OrderPaidSubscriber.php` — créé
- `src/Mailer/OrderConfirmationMailer.php` — créé
- `src/Controller/PaymentController.php` — créé
- `src/Controller/FakePaymentController.php` — créé
- `src/Controller/CheckoutController.php` — modifié
- `src/Entity/Product.php` — modifié
- `src/Entity/Order.php` — modifié
- `templates/payment/fake.html.twig` — créé
- `templates/emails/order_confirmation.html.twig` — créé
- `templates/emails/order_confirmation.txt.twig` — créé
- `templates/order/show.html.twig` — modifié
- `config/services.yaml` — modifié
- `config/packages/messenger.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `.env.test` — modifié
- `phpunit.dist.xml` — modifié
- `tests/Support/PaiementTestTrait.php` — créé
- `tests/Entity/ProductTest.php` — créé
- `tests/Payment/FakePaymentGatewayTest.php` — créé
- `tests/Payment/PaymentResultHandlerTest.php` — créé
- `tests/EventSubscriber/OrderPaidSubscriberTest.php` — créé
- `tests/Mailer/OrderConfirmationMailerTest.php` — créé
- `tests/Controller/FakePaymentControllerTest.php` — créé
- `tests/Controller/CheckoutControllerTest.php` — modifié
- `tests/Fixtures/AppStoryTest.php` — modifié
- `documentation-dev/2026-12-03_11-53_Paiement-factice.md` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié

## Résumé des changements

- **Passerelle** : `PaymentGatewayInterface::createPaymentUrl()` et son implémentation `FakePaymentGateway`. L'alias dans `services.yaml` est le point de bascule vers Stripe.
- **Parcours** : après le checkout, redirection vers `/paiement/{id}`, puis vers l'écran factice `/paiement-factice/{id}` et ses 3 boutons POST protégés par CSRF (jeton propre à chaque commande). Les routes sont réservées au propriétaire (`OrderVoter`), à une commande `pending_payment` et à `ROLE_USER`.
- **3 scénarios** :
  - **Succès** : transition `pay`.
  - **Échec** : aucune transition, message flash, retour à la commande avec un bouton « Payer ».
  - **Abandon** : transition `cancel`.
- **`PaymentResultHandler`** :
  - Tout se passe dans `wrapInTransaction`.
  - Verrou `PESSIMISTIC_WRITE` sur la commande, puis sur les produits triés par id, et contrôle du stock.
  - Si le stock est insuffisant, la commande reste `pending_payment`.
  - Le rejeu et le double clic sont sans effet.
- **Après paiement** : `OrderPaidSubscriber` écoute `workflow.order_process.completed.pay`.
  - Il décrémente le stock (`Product::decreaseStock()`).
  - Il programme l'email de confirmation, sauf pendant le chargement des fixtures.
  - L'email (`TemplatedEmail`, lignes figées de la commande, total, lien) part seulement après le commit, de façon synchrone (routage Messenger async supprimé). Il est visible dans Mailpit sans worker.
- **Tests** : 3 scénarios fonctionnels, 403 pour la commande d'un autre client, CSRF, rejeu, stock insuffisant, produit supprimé, email après commit, subscriber, fixtures. `MAILER_DSN=null://null` est forcé dans `phpunit.dist.xml`.

## Raison

Étape 10 de `PLAN.md` et modules « Paiement factice » et « Après paiement » du cahier des charges : 3 boutons, `PaymentGatewayInterface`, `EventSubscriber` sur `workflow.order_process.completed.pay`, email visible dans Mailpit, tests des 3 scénarios, audit de sécurité après le paiement.

## Vérification

`verificateur` : **OK**.
- PHPUnit : 110 tests, 360 assertions.
- `lint:container`, `lint:twig` et `lint:yaml` passent.
- `workflow:dump` est conforme.
- Le schéma est synchronisé et aucune migration n'est en attente.
- Les 3 routes de paiement et le subscriber sont enregistrés.
- Les visiteurs anonymes sont redirigés vers `/connexion`.

Après le correctif de `phpunit.dist.xml` par la session principale : PHPUnit relancé, 110 tests OK, 0 email dans Mailpit.

## Mémoire

`.claude/MEMORY.md` mis à jour :
- Décisions : 4 lignes ajoutées par `architecte`.
- Point de reprise.
- Points ouverts : audit de l'étape 10, expiration des commandes `pending_payment`, nom d'expéditeur provisoire, `pay` interdit dans EasyAdmin.

Étape 10 cochée dans `PLAN.md`.

## Message de commit proposé

```
feat: paiement factice (passerelle, écran 3 boutons, stock et email de confirmation après paiement)
```
