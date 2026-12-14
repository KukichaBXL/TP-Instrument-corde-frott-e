# Messages de contact stockés et administrés (ADR 0008, lot 6)

- **Date** : 2026-12-14 12:06
- **Branche** : feature/20-Contact-Admin

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | cadrage, brief, contrôle HTTP de `/contact` (FR / EN), rédaction de la fiche, mémoire |
| dev-symfony | sonnet (Sonnet 5.5) | entité, migration, service, contrôleur, CRUD admin, purge, fixtures, tests ciblés ; contrôles OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `migrations/Version20261214110239.php` — créé
- `src/Entity/ContactRequest.php` — créé
- `src/Enum/ContactRequestStatus.php` — créé
- `src/Repository/ContactRequestRepository.php` — créé
- `src/Service/ContactRequestHandler.php` — créé
- `src/Command/PurgeContactRequestsCommand.php` — créé
- `src/Controller/Admin/ContactRequestCrudController.php` — créé
- `src/Factory/ContactRequestFactory.php` — créé
- `templates/admin/field/contact_status.html.twig` — créé
- `tests/Command/PurgeContactRequestsCommandTest.php` — créé
- `tests/Controller/Admin/AdminContactTest.php` — créé
- `tests/Service/ContactRequestHandlerTest.php` — créé
- `src/Controller/ContactController.php` — modifié
- `src/Controller/Admin/DashboardController.php` — modifié
- `src/Service/Admin/DashboardStats.php` — modifié
- `src/Story/AppStory.php` — modifié
- `templates/admin/dashboard.html.twig` — modifié
- `templates/contact/index.html.twig` — modifié
- `assets/styles/admin.css` — modifié
- `assets/styles/pages.css` — modifié
- `config/services.yaml` — modifié
- `translations/messages+intl-icu.fr.yaml` — modifié
- `translations/messages+intl-icu.en.yaml` — modifié
- `docs/architecture/database-schema.md` — modifié
- `tests/Controller/ContactControllerTest.php` — modifié
- `tests/Controller/Admin/AdminAccesTest.php` — modifié
- `documentation-dev/2026-12-14_12-06_Messages-de-contact-lot-6.md` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Table `contact_request` (statut `new` / `read` / `processed`, `customer` `SET NULL`, `notified`, `processed_at`, index statut + date, aucune IP).
- `ContactRequestHandler::submit()` : enregistrement puis email ; échec SMTP = succès visiteur, `notified` faux. Pot de miel et limiteur inchangés ; client connecté prérempli et lié.
- Mention d'information sous le formulaire (FR + EN, clé `contact.privacy`) ; clé `flash.contact.failed` supprimée (inutile).
- Admin : `ContactRequestCrudController` (`ROLE_ADMIN`, filtres statut / date, recherche nom / email / objet, tri décroissant, badge sobre, édition du seul statut, suppression, pas de création), ouverture d'un message `new` → `read`, compteur dans le menu et tuile « Messages non lus ».
- `app:contact:purge [--dry-run]`, conservation `app.contact_retention_months` = 12.
- 4 messages de démo dans `AppStory` (compte admin intact).

Écarts à l'ADR : messages du client non affichés sur la fiche client (dépend du lot 5, `CustomerSummaryProvider` absent) ; `ContactRequest::setStatus()` délègue à `changeStatus()` pour le formulaire EasyAdmin ; `database-schema.md` en retard (`Address`, `StockMovement` non décrits).

## Raison

ADR 0008 §4 : ne plus perdre les messages de contact (remplace « aucun stockage » de l'ADR 0006), les traiter depuis le back-office, purge RGPD à 12 mois.

## Vérification

`verificateur` non lancé (consigne de l'utilisateur : pas de longue phase de tests). `dev-symfony` : `lint:container`, `lint:twig`, `lint:yaml`, `doctrine:schema:validate`, PHPStan (0 erreur), PHP-CS-Fixer (0 fichier) OK ; PHPUnit ciblé OK (77 tests : contact, admin, mailer contact, fixtures, `tests/Service/Admin`, `tests/Locale`, purge) ; suite complète confiée à la CI. Session principale : `/contact` en 200 en FR et EN, mention traduite.

## Mémoire

`.claude/MEMORY.md` : Point de reprise, Décisions (lot 6).

## Message de commit proposé

```
feat: messages de contact stockés, administration et purge RGPD (ADR 0008 lot 6)
```
