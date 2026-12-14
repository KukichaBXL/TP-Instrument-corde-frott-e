# Règle de mot de passe simplifiée, lien « Consulter » des commandes admin, navigation de l'espace client

- **Date** : 2026-12-14 01:01
- **Branche** : feature/18-BackOffice-Expedition

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | lien « Consulter » (`Action::DETAIL`) dans `OrderCrudController`, navigation `account/_nav.html.twig` sur les pages commandes, fiche, mémoire |
| verificateur | haiku | **OK** après le lien « Consulter » : lints, PHPStan, CS-Fixer, PHPUnit 707 tests |
| dev-symfony | sonnet | nouvelle règle `StrongPassword`, textes d'aide, tests adaptés ; suite complète OK (711 tests, 3042 assertions), PHPStan, CS-Fixer, lint:twig OK |
| verificateur | haiku | **interrompu à la demande de l'utilisateur** (« assez de tests ») avant la fin de PHPUnit |

**Échecs et reprises** : dernier passage de `verificateur` arrêté par l'utilisateur ; la suite complète avait déjà été exécutée et verte par `dev-symfony` sur l'état final du code.

## Fichier(s) modifié(s)

- `src/Controller/Admin/OrderCrudController.php` — modifié
- `templates/order/index.html.twig` — modifié
- `templates/order/show.html.twig` — modifié
- `src/Validator/StrongPassword.php` — modifié
- `src/Form/RegistrationFormType.php` — modifié
- `src/Form/PasswordChangeFormType.php` — modifié
- `src/Form/ResetPasswordFormType.php` — modifié
- `tests/Validator/StrongPasswordTest.php` — modifié
- `tests/Controller/AccountSecurityControllerTest.php` — modifié
- `tests/Controller/ResetPasswordControllerTest.php` — modifié
- `tests/Controller/AuthentificationTest.php` — modifié
- `tests/Controller/VerificationEmailTest.php` — modifié
- `documentation-dev/2026-12-14_01-01_Mot-de-passe-et-navigation.md` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Back-office : la liste des commandes n'offrait aucun lien vers le détail, seul endroit où figurent Expédier / Annuler / Rembourser / Note interne → `Action::DETAIL` ajouté sur l'index.
- Espace client : la sous-navigation du compte s'affiche aussi sur « Mes commandes » et le détail d'une commande.
- Mot de passe (inscription, changement, réinitialisation) : 8 caractères minimum + un chiffre + un caractère spécial, sans contrôle de robustesse (`PasswordStrength` retiré).

## Raison

Retours de l'utilisateur après test dans le navigateur ; règle de mot de passe jugée trop exigeante (décision explicite, remplace le choix de l'ADR 0007).

## Vérification

Dernier `verificateur` **interrompu par l'utilisateur**. Dernier état vérifié : suite complète verte chez `dev-symfony` (711 tests), PHPStan / CS-Fixer / lint:twig OK ; `verificateur` OK sur l'état précédent (707 tests). La CI GitHub rejouera tout au push.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Décisions » (règle de mot de passe, lien « Consulter », navigation client).

## Message de commit proposé

```
feat: lot 4 ADR 0008 (expédition, annulation, remboursement, note interne), mot de passe 8 caractères + chiffre + spécial, navigation admin et client
```
