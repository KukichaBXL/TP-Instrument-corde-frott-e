# Espace client, carnet d'adresses et adresse de livraison (ADR 0007, lot 1)

- **Date** : 2026-12-11 12:08
- **Branche** : feature/16-EspaceClient

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, mise à jour de `.claude/MEMORY.md`, rédaction de la fiche |
| dev-symfony | sonnet | implémentation du lot 1 (profil `User`, `StrongPassword`, `/mon-compte`, `Address` / `AddressBook` / `AddressVoter`, snapshot `shipping_*`, checkout avec adresse, fixtures) ; tests existants adaptés ; 335 tests OK |
| migrations | sonnet | migration `Version20261211100000` (table `address`, colonnes `user` et `order`, normalisation des emails), `down()` testé, fixtures rechargées, admin intact |
| testeur | sonnet | 138 tests ajoutés (473 au total) |
| verificateur | haiku | ÉCHEC : PHPStan (5 erreurs) et CS-Fixer (2 fichiers) dans les nouveaux tests |
| testeur | sonnet | reprise : corrections de style sans changer ce que vérifient les tests |
| verificateur | haiku | OK |

**Échecs et reprises** : premier passage de `verificateur` en ÉCHEC (PHPStan / CS-Fixer sur des tests), renvoyé à `testeur` (agent d'origine), second passage OK.

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié
- `assets/app.js` — modifié
- `assets/styles/account.css` — créé
- `config/packages/rate_limiter.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `config/services.yaml` — modifié
- `migrations/Version20261211100000.php` — créé
- `src/Controller/AccountController.php` — créé
- `src/Controller/AccountSecurityController.php` — créé
- `src/Controller/AddressController.php` — créé
- `src/Controller/Admin/OrderCrudController.php` — modifié
- `src/Controller/CheckoutController.php` — modifié
- `src/Dto/PasswordChangeRequest.php` — créé
- `src/Dto/ProfileData.php` — créé
- `src/Entity/Address.php` — créé
- `src/Entity/Order.php` — modifié
- `src/Entity/User.php` — modifié
- `src/Exception/AddressBookException.php` — créé
- `src/Exception/CheckoutException.php` — modifié
- `src/Factory/AddressFactory.php` — créé
- `src/Factory/OrderFactory.php` — modifié
- `src/Form/AddressFormType.php` — créé
- `src/Form/CheckoutFormType.php` — créé
- `src/Form/PasswordChangeFormType.php` — créé
- `src/Form/ProfileFormType.php` — créé
- `src/Form/RegistrationFormType.php` — modifié
- `src/Mailer/AccountMailer.php` — créé
- `src/Repository/AddressRepository.php` — créé
- `src/Repository/OrderRepository.php` — modifié
- `src/Security/Voter/AddressVoter.php` — créé
- `src/Service/Account/PasswordChanger.php` — créé
- `src/Service/Account/ProfileUpdater.php` — créé
- `src/Service/AddressBook.php` — créé
- `src/Service/CheckoutService.php` — modifié
- `src/Story/AppStory.php` — modifié
- `src/Validator/StrongPassword.php` — créé
- `src/ValueObject/PostalAddress.php` — créé
- `templates/_partials/postal_address.html.twig` — créé
- `templates/account/_nav.html.twig` — créé
- `templates/account/address_form.html.twig` — créé
- `templates/account/addresses.html.twig` — créé
- `templates/account/dashboard.html.twig` — créé
- `templates/account/password.html.twig` — créé
- `templates/account/profile.html.twig` — créé
- `templates/admin/order/shipping_address.html.twig` — créé
- `templates/base.html.twig` — modifié
- `templates/checkout/index.html.twig` — modifié
- `templates/emails/account/password_changed.html.twig` — créé
- `templates/emails/account/password_changed.txt.twig` — créé
- `templates/emails/order_confirmation.html.twig` — modifié
- `templates/emails/order_confirmation.txt.twig` — modifié
- `templates/order/show.html.twig` — modifié
- `tests/Architecture/MarkAsDefaultTest.php` — créé
- `tests/Controller/AccountControllerTest.php` — créé
- `tests/Controller/AccountSecurityControllerTest.php` — créé
- `tests/Controller/AddressControllerTest.php` — créé
- `tests/Controller/AdresseDeLivraisonAffichageTest.php` — créé
- `tests/Controller/AuthentificationTest.php` — modifié
- `tests/Controller/CheckoutAdresseTest.php` — créé
- `tests/Controller/CheckoutControllerTest.php` — modifié
- `tests/Controller/FakePaymentControllerTest.php` — modifié
- `tests/Entity/AddressTest.php` — créé
- `tests/Entity/OrderAdresseTest.php` — créé
- `tests/Entity/OrderItemTest.php` — modifié
- `tests/Entity/OrderTest.php` — modifié
- `tests/Entity/UserTest.php` — modifié
- `tests/Fixtures/AppStoryTest.php` — modifié
- `tests/Mailer/AccountMailerTest.php` — créé
- `tests/Mailer/OrderConfirmationMailerAdresseTest.php` — créé
- `tests/Repository/OrderRepositoryTest.php` — modifié
- `tests/Security/Voter/AddressVoterTest.php` — créé
- `tests/Security/Voter/OrderVoterTest.php` — modifié
- `tests/Service/AddressBookTest.php` — créé
- `tests/Service/CheckoutServiceAdresseTest.php` — créé
- `tests/Service/CheckoutServiceTest.php` — modifié
- `tests/Support/AdresseTestTrait.php` — créé
- `tests/Support/CommandeSansAdresseTestTrait.php` — créé
- `tests/Validator/StrongPasswordTest.php` — créé
- `tests/ValueObject/PostalAddressTest.php` — créé
- `tests/Workflow/OrderProcessTest.php` — modifié
- `documentation-dev/2026-12-11_12-08_Espace-client-lot-1.md` — créé

## Résumé des changements

- `User` : prénom, nom, téléphone, `pending_email` (nullables), email normalisé en minuscules (`setEmail`, migration).
- Contrainte composée `StrongPassword` (10 caractères min. + `PasswordStrength` moyen) à l'inscription et au changement de mot de passe.
- `/mon-compte` : tableau de bord (3 dernières commandes, adresse par défaut), profil, mot de passe (limiteur `account_credentials` 5 / 15 min par utilisateur, email « mot de passe modifié », autres sessions déconnectées), adresses. Lien d'en-tête vers `/mon-compte`, `/mes-commandes` conservé.
- `Address` (UUIDv7, `ON DELETE CASCADE`), `AddressBook` (max 10, adresse par défaut unique, verrou sur l'utilisateur), `AddressVoter`, pays FR, BE, LU, CH, MC.
- `new Order(User, PostalAddress)` : snapshot `shipping_*` sans setter ni FK ; `CheckoutService::placeOrder(User, Address)` ; `CheckoutFormType` limité aux adresses du client ; adresse affichée sur la commande, dans le back-office et l'email de confirmation.
- Fixtures : une adresse par défaut par client, deux pour `client@exemple.test`, commandes de démo avec adresse ; compte admin inchangé.

## Raison

Lot 1 de l'ADR 0007 (acceptée le 2026-12-07) : le client n'avait ni espace de compte ni adresse de livraison, et les mots de passe n'étaient pas contrôlés.

## Vérification

`verificateur` : **OK** (second passage) — 473 tests, lints container / Twig (48) / YAML (35), `doctrine:schema:validate`, PHPStan niveau 6, CS-Fixer, `declare(strict_types=1)` partout, aucun `float`.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Décisions » (écarts du lot 1), « Points ouverts » (tests, CSRF du checkout).

## Message de commit proposé

```
feat: espace client, carnet d'adresses et adresse de livraison (ADR 0007, lot 1)
```
