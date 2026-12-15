# Jeton CSRF invalide sur les formulaires admin faits main

- **Date** : 2026-12-15 10:25
- **Branche** : main

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | diagnostic (journal `var/log/dev.log`), correctif, vérification ciblée, rédaction de la fiche |
| verificateur | haiku | lints, PHPUnit complet, PHPStan, PHP-CS-Fixer : OK |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `src/Form/StockAdjustmentFormType.php` — modifié
- `src/Form/ShipmentFormType.php` — modifié
- `src/Form/RefundFormType.php` — modifié
- `src/Form/OrderNoteFormType.php` — modifié

## Résumé des changements

- Option `csrf_token_id` propre à chaque formulaire admin fait main (`admin_stock_adjustment`, `admin_order_shipment`, `admin_order_refund`, `admin_order_note`) : jeton avec état, en session, au lieu du jeton sans état `submit`.

## Raison

Dans le navigateur, « Le jeton CSRF est invalide » à l'ajustement de stock (journal : « double-submit info was used in a previous request but is now missing »). Le jeton sans état `submit` exige le double cookie posé par `csrf_protection_controller.js`, chargé par `app.js` sur la vitrine mais pas par EasyAdmin. Les tests ne le voyaient pas (le client de test n'utilise pas le double cookie). Rejoint le point ouvert R1 de l'audit du lot 4.

## Vérification

`verificateur` : **OK**. `lint:container`, `lint:twig` (73 fichiers) et `lint:yaml` (37 fichiers) OK ; PHPUnit 762 tests, 4619 assertions, OK (17 min) ; PHPStan OK ; PHP-CS-Fixer 0 fichier sur 225. Le test instable `AdminOrderTransitionerTest.php:61` (1 erreur au passage du matin, avant le correctif) n'a pas échoué. Navigateur : ajustements de stock enregistrés à 10 h 26 et 10 h 28 sans refus CSRF dans le journal.

## Mémoire

Inchangé.

## Message de commit proposé

```
fix: jeton CSRF avec état sur les formulaires admin (stock, expédition, remboursement, note)
```
