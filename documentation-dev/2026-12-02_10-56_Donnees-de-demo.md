# Données de démo (étape 5)

- **Date** : 2026-12-02 10:56
- **Branche** : feature/06-donnees-demo

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, correction du nom de table `order` dans `Order.php`, rédaction de la fiche |
| testeur | sonnet | Factories Foundry, story de démo, images générées ; a signalé le bug du nom de table `order` |
| verificateur | haiku | Lints, `doctrine:schema:validate`, chargement des fixtures, comptage : OK |

**Échecs et reprises** : le premier chargement des fixtures par `testeur` a échoué (`SQLSTATE[42000]`), car `order` est un mot réservé SQL non cité dans le mapping. La session principale a corrigé le mapping, puis `verificateur` a validé.

## Fichier(s) modifié(s)

- `src/Factory/UserFactory.php` — créé
- `src/Factory/ProductFactory.php` — créé
- `src/Factory/OrderFactory.php` — créé
- `src/Factory/OrderItemFactory.php` — créé
- `src/Story/AppStory.php` — modifié
- `src/DataFixtures/AppFixtures.php` — modifié
- `src/Entity/Order.php` — modifié
- `PLAN.md` — modifié
- `fixtures/generer-images.php` — créé
- `fixtures/images/violon.jpg` — créé
- `fixtures/images/alto.jpg` — créé
- `fixtures/images/violoncelle.jpg` — créé
- `fixtures/images/contrebasse.jpg` — créé
- `fixtures/images/archet.jpg` — créé
- `fixtures/images/accessoire.jpg` — créé

## Résumé des changements

- Factories Foundry pour `User`, `Product`, `Order` et `OrderItem` :
  - mots de passe hachés par le hasher Symfony ;
  - catalogue de 15 instruments à cordes frottées, prix en centimes ;
  - lignes de commande ajoutées via `Order::addItem()`.
- `AppStory` crée les comptes suivants, tous avec le mot de passe `demo1234` :
  - `admin@exemple.test` (admin) ;
  - `client@exemple.test` ;
  - 3 clients aléatoires.
- `AppStory` crée aussi 15 produits et 6 commandes, une par statut.
- `AppFixtures` appelle `AppStory::load()`, car `doctrine:fixtures:load` ne détecte pas la story seule.
- 6 images JPEG sont générées avec GD par `fixtures/generer-images.php`. Leurs sources sont versionnées dans `fixtures/images/`. Chaque chargement les recopie dans `public/uploads/products/` (ignoré par git).
- `Order.php` : le nom de table est désormais cité (`` `order` ``), comme dans la migration existante.

## Raison

L'étape 5 de `PLAN.md` demande des données de démo réalistes. La correction du mapping de `Order` débloque toute écriture de commande.

## Vérification

`verificateur` : **OK**.
- Lints (conteneur, Twig, YAML) : OK.
- `doctrine:schema:validate` : OK, aucune migration requise.
- `doctrine:fixtures:load -n` : OK. Comptage : user 5, product 15, order 6, order_item 10.
- Réserve : PHPUnit passe à vide (aucun test).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise » et « Points ouverts ».

## Message de commit proposé

```
feat: ajouter les données de démo (factories Foundry, story, images) et citer la table order
```
