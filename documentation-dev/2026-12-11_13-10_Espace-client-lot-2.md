# Mot de passe oublié, changement et vérification d'email (ADR 0007, lot 2)

- **Date** : 2026-12-11 13:10
- **Branche** : feature/16-EspaceClient

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, mise à jour de `.claude/MEMORY.md`, rédaction de la fiche |
| dev-symfony | sonnet | installation de `symfonycasts/reset-password-bundle` et `symfonycasts/verify-email-bundle` ; mot de passe oublié, changement d'email par lien signé, vérification de l'email à l'inscription, blocage du checkout et du paiement pour un compte non vérifié ; 473 tests OK |
| migrations | sonnet | migration `Version20261211113235` (table `reset_password_request`, `user.is_verified` + comptes existants marqués vérifiés), `down()` testé, fixtures rechargées, admin intact et vérifié |
| testeur | sonnet | 76 tests ajoutés (549 au total), PHPStan et CS-Fixer OK |
| verificateur | haiku | OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

Fichiers propres au lot 2 :

- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `config/bundles.php` — modifié
- `config/reference.php` — modifié
- `config/packages/reset_password.yaml` — créé
- `config/packages/verify_email.yaml` — créé
- `migrations/Version20261211113235.php` — créé
- `src/Controller/EmailVerificationController.php` — créé
- `src/Controller/FakePaymentController.php` — modifié
- `src/Controller/PaymentController.php` — modifié
- `src/Controller/RegistrationController.php` — modifié
- `src/Controller/ResetPasswordController.php` — créé
- `src/Dto/EmailChangeRequest.php` — créé
- `src/Entity/ResetPasswordRequest.php` — créé
- `src/Factory/UserFactory.php` — modifié
- `src/Form/EmailChangeFormType.php` — créé
- `src/Form/ForgotPasswordFormType.php` — créé
- `src/Form/ResetPasswordFormType.php` — créé
- `src/Repository/ResetPasswordRequestRepository.php` — créé
- `src/Service/Account/EmailChangeResult.php` — créé
- `src/Service/Account/EmailChangeService.php` — créé
- `src/Service/Account/EmailVerifier.php` — créé
- `src/Service/Account/PasswordResetter.php` — créé
- `src/Service/UserRegistration.php` — modifié
- `templates/account/_verify_notice.html.twig` — créé
- `templates/account/email.html.twig` — créé
- `templates/emails/account/email_change_confirmation.html.twig` — créé
- `templates/emails/account/email_change_confirmation.txt.twig` — créé
- `templates/emails/account/email_changed.html.twig` — créé
- `templates/emails/account/email_changed.txt.twig` — créé
- `templates/emails/account/reset_password.html.twig` — créé
- `templates/emails/account/reset_password.txt.twig` — créé
- `templates/emails/account/verify_email.html.twig` — créé
- `templates/emails/account/verify_email.txt.twig` — créé
- `templates/reset_password/check_email.html.twig` — créé
- `templates/reset_password/request.html.twig` — créé
- `templates/reset_password/reset.html.twig` — créé
- `templates/security/login.html.twig` — modifié
- `tests/Architecture/MutationsDeCompteTest.php` — créé
- `tests/Controller/ChangementEmailTest.php` — créé
- `tests/Controller/CompteNonVerifieTest.php` — créé
- `tests/Controller/ResetPasswordControllerTest.php` — créé
- `tests/Controller/VerificationEmailTest.php` — créé
- `tests/Service/Account/EmailChangeServiceTest.php` — créé
- `tests/Service/CheckoutServiceVerificationTest.php` — créé
- `tests/Support/LienEmailTestTrait.php` — créé
- `documentation-dev/2026-12-11_13-10_Espace-client-lot-2.md` — créé

Fichiers du lot 1 modifiés à nouveau (voir la fiche `2026-12-11_12-08_Espace-client-lot-1.md`) :

- `.claude/MEMORY.md` — modifié
- `assets/styles/account.css` — créé
- `config/packages/rate_limiter.yaml` — modifié
- `src/Controller/AccountSecurityController.php` — créé
- `src/Controller/CheckoutController.php` — modifié
- `src/Entity/User.php` — modifié
- `src/Exception/CheckoutException.php` — modifié
- `src/Mailer/AccountMailer.php` — créé
- `src/Service/Account/PasswordChanger.php` — créé
- `src/Service/CheckoutService.php` — modifié
- `templates/account/_nav.html.twig` — créé
- `templates/account/dashboard.html.twig` — créé
- `templates/account/profile.html.twig` — créé
- `templates/checkout/index.html.twig` — modifié
- `templates/order/show.html.twig` — modifié
- `tests/Fixtures/AppStoryTest.php` — modifié

## Résumé des changements

- **Mot de passe oublié** (`/mot-de-passe-oublie`) : réponse identique que le compte existe ou non, lien valable 30 min, une demande par compte toutes les 15 min, limiteur IP `password_reset_request` (3 / 15 min), nouveau mot de passe soumis à `StrongPassword`, demandes supprimées à tout changement de mot de passe (y compris depuis `/mon-compte`), lien sur `/connexion`.
- **Changement d'email** (`/mon-compte/email`) : mot de passe actuel exigé, limiteur `account_credentials`, lien signé (1 h) envoyé à la nouvelle adresse (`pending_email`), message identique que l'adresse soit libre ou prise, unicité revérifiée à la confirmation, notification à l'ancienne adresse.
- **Vérification à l'inscription** : `user.is_verified`, lien signé (1 h), renvoi limité (`email_verification_resend`, 3 / 15 min). Un compte non vérifié se connecte, navigue et remplit son panier, mais ne peut ni commander ni payer (blocage dans `CheckoutService`, `CheckoutController`, `PaymentController`, `FakePaymentController`) ; bandeau avec bouton de renvoi.
- Comptes existants et comptes des fixtures vérifiés ; compte admin inchangé.
- Emails HTML + texte sans ressource externe, envoyés après `flush` sans propager d'erreur.

## Raison

Lot 2 de l'ADR 0007 et point 7 (vérification à l'inscription), validés par l'utilisateur le 2026-12-07 ; réduit aussi le risque d'audit M2 (emails de commande vers des adresses arbitraires).

## Vérification

`verificateur` : **OK** — 549 tests (2394 assertions), lints container / Twig (61) / YAML (37), mapping Doctrine valide (synchronisation vérifiée par `migrations`), PHPStan niveau 6, CS-Fixer, `declare(strict_types=1)` partout sauf `config/bundles.php` et `config/reference.php` (réécrits par Flex, exception connue).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire » (ADR 0007), « Décisions » (lot 2), « Points ouverts ».

## Message de commit proposé

```
feat: mot de passe oublié, changement et vérification d'email (ADR 0007, lot 2)
```
