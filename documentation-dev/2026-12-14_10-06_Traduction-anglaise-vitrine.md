# Traduction anglaise de la vitrine

- **Date** : 2026-12-14 10:06
- **Branche** : feature/19-Traduction-Vitrine

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | cadrage du périmètre avec l'utilisateur, décisions techniques, contrôle HTTP rapide FR / EN, rédaction de la fiche |
| dev-symfony | sonnet (Sonnet 5.5) | traduction de la vitrine, de l'espace client et des emails client, sélecteur de langue, colonne `user.locale` + migration ; lints OK |

**Échecs et reprises** : en cours de mission, l'utilisateur a demandé **aucun test** : `testeur` et `verificateur` supprimés, PHPUnit non lancé (un premier lancement par `dev-symfony` avant la consigne n'a rendu aucun résultat).

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié
- `assets/styles/app.css` — modifié
- `config/packages/framework.yaml` — modifié
- `src/Controller/AccountController.php` — modifié
- `src/Controller/AccountSecurityController.php` — modifié
- `src/Controller/AddressController.php` — modifié
- `src/Controller/CheckoutController.php` — modifié
- `src/Controller/ContactController.php` — modifié
- `src/Controller/EmailVerificationController.php` — modifié
- `src/Controller/FakePaymentController.php` — modifié
- `src/Controller/PaymentController.php` — modifié
- `src/Controller/RegistrationController.php` — modifié
- `src/Controller/ResetPasswordController.php` — modifié
- `src/Entity/Address.php` — modifié
- `src/Entity/User.php` — modifié
- `src/Enum/OrderEmail.php` — modifié
- `src/Exception/AddressBookException.php` — modifié
- `src/Exception/CheckoutException.php` — modifié
- `src/Form/AddressFormType.php` — modifié
- `src/Form/CheckoutFormType.php` — modifié
- `src/Form/ContactFormType.php` — modifié
- `src/Form/EmailChangeFormType.php` — modifié
- `src/Form/ForgotPasswordFormType.php` — modifié
- `src/Form/PasswordChangeFormType.php` — modifié
- `src/Form/ProfileFormType.php` — modifié
- `src/Form/RegistrationFormType.php` — modifié
- `src/Form/ResetPasswordFormType.php` — modifié
- `src/Mailer/AccountMailer.php` — modifié
- `src/Mailer/OrderMailer.php` — modifié
- `src/Twig/Components/AddToCartButtonComponent.php` — modifié
- `src/Twig/MoneyExtension.php` — modifié
- `src/Twig/ProductBadgeExtension.php` — modifié
- `src/Validator/StrongPassword.php` — modifié
- `src/ValueObject/PostalAddress.php` — modifié
- `templates/_partials/flash.html.twig` — modifié
- `templates/_partials/order_timeline.html.twig` — modifié
- `templates/_partials/postal_address.html.twig` — modifié
- `templates/_partials/product_badges.html.twig` — modifié
- `templates/_partials/product_card.html.twig` — modifié
- `templates/_partials/reassurance.html.twig` — modifié
- `templates/_partials/status_badge.html.twig` — modifié
- `templates/account/_nav.html.twig` — modifié
- `templates/account/_verify_notice.html.twig` — modifié
- `templates/account/address_form.html.twig` — modifié
- `templates/account/addresses.html.twig` — modifié
- `templates/account/dashboard.html.twig` — modifié
- `templates/account/email.html.twig` — modifié
- `templates/account/password.html.twig` — modifié
- `templates/account/profile.html.twig` — modifié
- `templates/base.html.twig` — modifié
- `templates/cart/index.html.twig` — modifié
- `templates/catalogue/index.html.twig` — modifié
- `templates/catalogue/show.html.twig` — modifié
- `templates/checkout/index.html.twig` — modifié
- `templates/components/AddToCartButtonComponent.html.twig` — modifié
- `templates/components/CartCounterComponent.html.twig` — modifié
- `templates/components/CartLiveComponent.html.twig` — modifié
- `templates/contact/index.html.twig` — modifié
- `templates/emails/account/email_change_confirmation.html.twig` — modifié
- `templates/emails/account/email_change_confirmation.txt.twig` — modifié
- `templates/emails/account/email_changed.html.twig` — modifié
- `templates/emails/account/email_changed.txt.twig` — modifié
- `templates/emails/account/password_changed.html.twig` — modifié
- `templates/emails/account/password_changed.txt.twig` — modifié
- `templates/emails/account/reset_password.html.twig` — modifié
- `templates/emails/account/reset_password.txt.twig` — modifié
- `templates/emails/account/verify_email.html.twig` — modifié
- `templates/emails/account/verify_email.txt.twig` — modifié
- `templates/emails/order_cancelled.html.twig` — modifié
- `templates/emails/order_cancelled.txt.twig` — modifié
- `templates/emails/order_confirmation.html.twig` — modifié
- `templates/emails/order_confirmation.txt.twig` — modifié
- `templates/emails/order_refunded.html.twig` — modifié
- `templates/emails/order_refunded.txt.twig` — modifié
- `templates/emails/order_shipped.html.twig` — modifié
- `templates/emails/order_shipped.txt.twig` — modifié
- `templates/home/_temoignages.html.twig` — modifié
- `templates/home/index.html.twig` — modifié
- `templates/order/index.html.twig` — modifié
- `templates/order/show.html.twig` — modifié
- `templates/pages/credits.html.twig` — modifié
- `templates/pages/maison.html.twig` — modifié
- `templates/pages/services.html.twig` — modifié
- `templates/payment/fake.html.twig` — modifié
- `templates/registration/register.html.twig` — modifié
- `templates/reset_password/check_email.html.twig` — modifié
- `templates/reset_password/request.html.twig` — modifié
- `templates/reset_password/reset.html.twig` — modifié
- `templates/security/login.html.twig` — modifié
- `tests/Mailer/AccountMailerTest.php` — modifié
- `tests/Mailer/OrderMailerTest.php` — modifié
- `tests/Service/Account/EmailChangeServiceTest.php` — modifié
- `documentation-dev/2026-12-14_10-06_Traduction-anglaise-vitrine.md` — créé
- `migrations/Version20261214084249.php` — créé
- `src/Controller/LocaleController.php` — créé
- `src/Locale/LocaleSubscriber.php` — créé
- `src/Locale/SafeRedirectPath.php` — créé
- `src/Twig/EnumLabelExtension.php` — créé
- `tests/Controller/LocaleTest.php` — créé
- `tests/Locale/SafeRedirectPathTest.php` — créé
- `tests/Locale/TraductionsTest.php` — créé
- `tests/Mailer/EmailsTraduitsTest.php` — créé
- `translations/messages+intl-icu.en.yaml` — créé
- `translations/messages+intl-icu.fr.yaml` — créé
- `translations/validators.en.yaml` — créé
- `translations/validators.fr.yaml` — créé
- `documentation-dev/2026-12-14_10-06_Traduction-anglaise-vitrine.md` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié

## Résumé des changements

- Périmètre (choix utilisateur) : vitrine publique, espace client et emails client en anglais ; back-office EasyAdmin, email `contact.*` (vers la boutique), données produit et `credits.json` restent en français ; URL inchangées.
- Langue par cookie `locale` (`fr` | `en`, défaut `fr`) lu par `App\Locale\LocaleSubscriber` (priorité 20) ; `/admin` toujours en `fr` ; pas de détection `Accept-Language`.
- Sélecteur FR / EN dans l'en-tête : `POST /langue/{locale}` (`app_locale_switch`, CSRF `locale_switch` de session, 403 si invalide), cookie 1 an `SameSite=Lax` `httpOnly`, redirection limitée aux chemins relatifs sûrs (`SafeRedirectPath`), sinon `app_home` ; met à jour `User.locale` si connecté ; fonctionne sans JS.
- `user.locale` `VARCHAR(2) NOT NULL DEFAULT 'fr'` (migration `Version20261214084249`, appliquée en dev), posée à l'inscription ; `OrderMailer` / `AccountMailer` rendent l'email et le sujet dans la langue du client, y compris depuis l'admin.
- Traductions : `messages+intl-icu.{fr,en}.yaml` (443 clés), `validators.{fr,en}.yaml` (37 clés, sans ICU à cause de `{{ limit }}`) ; flashs en clés ; enums via filtres `enum_label` / `enum_plural` (`label()` inchangé pour l'admin) ; pluriel naïf du catalogue corrigé ; montants `€1,234.56` en anglais ; pays des adresses selon la locale.

## Raison

Traduction anglaise prévue (PLAN.md, bonus ; langue choisie à l'étape 0), réduite à la vitrine pour tenir le temps imparti ; l'utilisateur considère le projet terminé après cette étape (suite à décider).

## Vérification

`verificateur` **non lancé, à la demande de l'utilisateur** (aucun test). Contrôles rapides de `dev-symfony` : `lint:twig`, `lint:yaml`, `lint:container`, `doctrine:schema:validate` OK, `debug:translation --only-missing` sans clé manquante sur la vitrine. Session principale : `/`, `/catalogue`, `/panier`, `/connexion`, `/la-maison`, `/contact` en 200, et en anglais avec `locale=en` (`<html lang="en">`, titres traduits). Risques connus : tests existants affirmant un texte ou un HTML précis (apostrophes échappées dans les emails), 4 nouveaux fichiers de test jamais exécutés, `use` non trié dans `AddressFormType` (PHP-CS-Fixer), docblock vide dans `LocaleTest` ; la CI GitHub lancera PHPUnit au push. Rendu du sélecteur (mobile, sombre) non vérifié dans un navigateur.

### Correctifs après échec de la CI (session principale)

CI en échec sur les deux jobs (lint + PHPUnit), reproduit en local :
- PHPStan : `array_values` inutile dans `tests/Locale/TraductionsTest.php` ; PHP-CS-Fixer : `use` non trié dans `src/Form/AddressFormType.php`, docblock vide dans `tests/Controller/LocaleTest.php`.
- **Bug réel** : message du bouton d'ajout au panier affiché sous forme de clé (`cart.feedback.added`) → `|trans` ajouté dans `templates/components/AddToCartButtonComponent.html.twig`.
- Le champ `_token` du sélecteur de langue (présent sur toutes les pages) était lu par les tests de paiement à la place de celui du formulaire → renommé `_locale_token` (`templates/base.html.twig`, `src/Controller/LocaleController.php`, `tests/Controller/LocaleTest.php`).
- `LocaleTest` : `/admin` ne redirige plus (vrai tableau de bord), `followRedirect()` retiré ; `TraductionsTest` : le texte d'une option ICU (`{Bonjour,}`) était pris pour une variable, expression régulière corrigée.

Résultat : PHPStan et PHP-CS-Fixer OK, `lint:twig` OK, les 90 tests des classes concernées OK (premier passage complet : 750 tests, 1 erreur et 10 échecs, tous dans ces classes) ; suite complète non relancée (17 min), confirmée par la CI au prochain push.

## Mémoire

`.claude/MEMORY.md` : Point de reprise, À faire, Décisions (traduction). `PLAN.md` : traduction cochée (périmètre vitrine).

## Message de commit proposé

```
feat: traduction anglaise de la vitrine (cookie de langue, sélecteur FR/EN, emails client dans la langue du compte)
```
