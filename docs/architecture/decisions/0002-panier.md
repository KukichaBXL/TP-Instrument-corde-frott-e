# 0002 — Panier en session et Live Components

- Date : 2026-12-03
- Statut : accepté
- Étape : 8 de `PLAN.md` (exécution : `dev-symfony` puis `testeur`)

## Contexte

Le cahier des charges impose un module Panier (ajout, modification des quantités, suppression, sous-total en direct) réalisé **uniquement** avec des Live Components Symfony UX, sans `fetch()` manuel, et des tests PHPUnit sur le panier. CLAUDE.md §4.2 fixe `App\Service\CartService` (session via `RequestStack::getSession()`, paires `[productUuid => quantity]`), `CartLiveComponent` et `AddToCartButtonComponent` en `#[AsLiveComponent]`. Les montants sont des `int` en centimes. La commande (`Order`, workflow `order_process`) relève de l'étape 9 : **aucune modification de schéma ni migration** ici.

Constats sur le code existant :

- `symfony/ux-live-component` 3.8.1 : l'option `csrf` d'`#[AsLiveComponent]` n'existe plus (supprimée en 3.0). Les requêtes Live sont protégées par l'exigence des en-têtes `X-Requested-With: XMLHttpRequest` et `Accept: application/vnd.live-component+html` (requête non « simple » → pré-vol CORS refusé en cross-origin). Le CSRF stateless de `config/packages/csrf.yaml` (`submit`, `authenticate`, `logout`) n'est pas concerné.
- Pare-feu `main` : `session_fixation_strategy` par défaut `migrate` (les attributs de session survivent à la connexion), `logout.invalidate_session` par défaut `true`.
- UUID stockés en `BINARY(16)` (ADR 0001) : une requête `IN (...)` doit passer les identifiants en binaire.

## Décision

### 1. Accès : panier ouvert aux anonymes

Le panier fonctionne sans compte. À la connexion, la stratégie `migrate` conserve la session, donc le panier : **aucun code de fusion**. La déconnexion invalide la session et vide le panier (comportement accepté). L'obligation d'être connecté s'appliquera au checkout (étape 9), pas au panier.

### 2. Stockage en session

- Clé de session : `cart` (constante `CartService::SESSION_KEY`).
- Valeur : `array<string, int>`, clé = UUID du produit au format RFC 4122 (`$uuid->toRfc4122()`), valeur = quantité `>= 1`. Ordre d'insertion = ordre d'affichage.
- Une clé par produit : le panier est fusionné par construction, ce qui répond au point ouvert « unicité `(order_id, product_id)` » (l'étape 9 itère sur les lignes sans doublon).
- Rien d'autre en session : ni prix, ni nom, ni total (toujours recalculés depuis la base).

### 3. Règles métier

| Cas | Règle |
|---|---|
| Quantité minimale | 1. `setQuantity(…, q <= 0)` retire la ligne. `add()` avec `q < 1` lève `\InvalidArgumentException` (erreur de programmation ; le composant borne avant l'appel). |
| Quantité maximale | `min(stock, CartService::MAX_QUANTITY_PER_LINE)` avec `MAX_QUANTITY_PER_LINE = 10`. |
| Plafonnement au stock | À l'écriture (`add`, `setQuantity`) et à la lecture (`getCart`) : la quantité est ramenée au maximum autorisé. Pas de réservation de stock : le stock n'est décrémenté qu'au paiement (étape 10) et re-vérifié dans la transaction du checkout (étape 9). |
| Produit en rupture (`stock = 0`) | `add()` refuse (retourne `0`, n'écrit rien) ; le bouton est désactivé sur la fiche. Une ligne déjà en panier dont le stock tombe à 0 est retirée par `getCart()`. |
| Ajout d'un produit déjà présent | Cumul des quantités, puis plafonnement. |
| Clé invalide en session (non-UUID, valeur non entière ou `< 1`) | Ignorée et supprimée de la session à la lecture. |
| Produit supprimé du catalogue | Ligne supprimée de la session par `getCart()`. |
| Signalement | Toute correction faite par `getCart()` positionne `Cart::$adjusted = true` ; le composant affiche « Votre panier a été ajusté selon les disponibilités. » |

### 4. API publique de `App\Service\CartService`

`final class`, constructeur `(private readonly RequestStack $requestStack, private readonly ProductRepository $products)`.

```php
public const SESSION_KEY = 'cart';
public const MAX_QUANTITY_PER_LINE = 10;

/** Ajoute (cumul) et plafonne ; retourne la quantité effective de la ligne (0 si refusé : rupture). */
public function add(Product $product, int $quantity = 1): int;

/** Fixe la quantité ; <= 0 ou produit inconnu → ligne retirée et retour 0 ; sinon quantité plafonnée retournée. */
public function setQuantity(Uuid $productId, int $quantity): int;

public function remove(Uuid $productId): void;   // sans effet si absent
public function clear(): void;

/** Panier enrichi, nettoyé et plafonné ; une seule requête produits. */
public function getCart(): Cart;

/** Nombre total d'articles lu en session seule (sans base) ; 0 sans démarrer de session si la requête n'en a pas. */
public function getTotalQuantity(): int;
```

- `getTotalQuantity()` sert au compteur de l'en-tête affiché sur toutes les pages : si `! $request->hasPreviousSession()`, retourner `0` **sans** appeler `getSession()->get()` (évite de démarrer une session, et donc d'envoyer un cookie, pour chaque visiteur anonyme).
- `setQuantity()` / `increment` côté composant passent par `ProductRepository::find()` (une requête, ligne unique).

DTO en lecture seule (`App\Dto`) :

```php
final readonly class CartLine {
    public function __construct(public Product $product, public int $quantity, public int $lineTotalInCents) {}
}
final readonly class Cart {
    /** @param list<CartLine> $lines */
    public function __construct(public array $lines, public int $subtotalInCents, public int $totalQuantity, public bool $adjusted = false) {}
    public function isEmpty(): bool;
}
```

`lineTotalInCents = priceInCents * quantity`, `subtotalInCents = Σ lineTotalInCents` : arithmétique entière uniquement.

### 5. Chargement des produits (pas de N+1)

Nouvelle méthode `ProductRepository::findIndexedByIds(array $ids): array` (`@param list<Uuid> $ids`, `@return array<string, Product>` indexé par `toRfc4122()`) : retour immédiat `[]` si `$ids` vide ; sinon une requête `WHERE p.id IN (:ids)` avec `setParameter('ids', array_map(static fn (Uuid $id) => $id->toBinary(), $ids), ArrayParameterType::BINARY)` (les UUID sont en `BINARY(16)`, un tableau d'objets `Uuid` ne serait pas converti). Nom choisi pour ne pas ressembler à un `findBy*` magique.

### 6. Composants (`src/Twig/Components/`, templates `templates/components/`)

Tous `final`, `use DefaultActionTrait;`, dépendances par promotion `private readonly`.

**`AddToCartButtonComponent`** (`#[AsLiveComponent]`, `use ComponentToolsTrait;`)

- `#[LiveProp] public Product $product` — non modifiable ; seul l'identifiant circule (hydratation Doctrine, prop signée par checksum). Le prix n'est jamais une prop.
- `#[LiveProp(writable: true)] public int $quantity = 1` — sélecteur `<input type="number" min="1" max="…" data-model="quantity">`.
- `public ?string $feedback = null` (non `LiveProp`, éphémère).
- `#[LiveAction] add(CartService $cart): void` : borne `quantity` dans `[1, MAX_QUANTITY_PER_LINE]` (valeur client non fiable), appelle `$cart->add($this->product, $q)`, renseigne `feedback` (« Ajouté au panier », « Quantité limitée au stock disponible », « Produit indisponible »), remet `quantity` à 1, puis `$this->emit('cart:updated')`.
- Template : bouton `data-action="live#action" data-live-action-param="add"`, désactivé si `product.stock == 0`.

**`CartLiveComponent`** (`#[AsLiveComponent]`, `use ComponentToolsTrait;`)

- **Aucune `LiveProp`** : l'état est la session. Le template lit `computed.cart` (méthode `getCart(): Cart`, mise en cache par rendu), jamais un montant venant du client.
- Actions, toutes avec `#[LiveArg] string $productId` : `increment`, `decrement` (via `setQuantity(id, quantité courante ± 1)`), `remove` ; plus `clear()` sans argument. Validation : `Uuid::isValid($productId)` sinon `BadRequestHttpException` ; puis `Uuid::fromString()`. Chaque action se termine par `$this->emit('cart:updated')`.
- Modification des quantités par boutons « − » / « + » (pas de saisie libre : évite une prop tableau modifiable) ; « Retirer » par ligne ; « Vider le panier ». Bouton « + » désactivé quand la quantité atteint le maximum.
- Affichage : image (`product_thumb`), nom (lien fiche), prix unitaire, quantité, total ligne, sous-total, tous formatés avec le filtre `|price`. Message d'ajustement si `cart.adjusted`. Panier vide : message + lien catalogue. Pas de bouton « Commander » actif tant que l'étape 9 n'existe pas.

**`CartCounterComponent`** (`#[AsLiveComponent]`, en-tête)

- Aucune prop ; `#[LiveListener('cart:updated')] public function refresh(): void {}` déclenche le re-rendu.
- Affiche un lien vers `/panier` : « Panier (N) » avec `N = CartService::getTotalQuantity()`.
- Choisi plutôt qu'un rafraîchissement de page ou un événement navigateur + JavaScript : reste 100 % Live, aucun JS écrit.

### 7. Routes, contrôleur, templates

- `src/Controller/CartController.php` : `#[Route('/panier', name: 'app_cart', methods: ['GET'])]`, rend `cart/index.html.twig` sans logique (le composant fait le reste). Accès public.
- `templates/cart/index.html.twig` : titre + `<twig:CartLiveComponent />`.
- `templates/catalogue/show.html.twig` : `<twig:AddToCartButtonComponent :product="product" />` dans `div.product__actions`.
- `templates/base.html.twig` : `<twig:CartCounterComponent />` dans la navigation, visible connecté ou non.
- Cartes du catalogue : **pas de bouton** à cette étape (le choix de quantité et la vérification du stock se font sur la fiche ; évite 9 composants Live par page). Ajout possible plus tard sans changement d'API.
- `assets/styles/app.css` : styles minimaux (tableau du panier, compteur, état désactivé).

### 8. Sécurité

- Aucun montant, nom ni stock reçu du client : seuls `productId` (validé) et `quantity` (bornée puis plafonnée côté serveur) entrent.
- CSRF : protection native UX 3.x (en-têtes requis, same-origin) ; **ne pas** installer ni configurer de CORS autorisant `X-Requested-With` sur `/_components`. Aucun changement à `csrf.yaml` ni à `security.yaml`.
- Panier lié à la session : pas d'IDOR possible (aucun identifiant de panier exposé).

## Fichiers

| Fichier | Statut |
|---|---|
| `src/Service/CartService.php` | créé |
| `src/Dto/Cart.php`, `src/Dto/CartLine.php` | créés |
| `src/Repository/ProductRepository.php` | modifié (`findIndexedByIds`) |
| `src/Twig/Components/AddToCartButtonComponent.php`, `CartLiveComponent.php`, `CartCounterComponent.php` | créés |
| `templates/components/AddToCartButtonComponent.html.twig`, `CartLiveComponent.html.twig`, `CartCounterComponent.html.twig` | créés |
| `src/Controller/CartController.php`, `templates/cart/index.html.twig` | créés |
| `templates/catalogue/show.html.twig`, `templates/base.html.twig`, `assets/styles/app.css` | modifiés |
| `tests/Service/CartServiceTest.php` | créé (`testeur`) |
| `tests/Twig/Components/*Test.php`, `tests/Controller/CartControllerTest.php` | créés (`testeur`, si base de test disponible) |

Aucune migration, aucun changement au workflow `order_process` ni aux événements.

## Tests (à confier à `testeur`)

**Unitaires — `tests/Service/CartServiceTest.php`** (`TestCase`, sans base) : `RequestStack` contenant une `Request` munie d'une `Session(new MockArraySessionStorage())` ; `ProductRepository` simulé (`createMock`) ; produits créés par `new Product()` + setters (prix, stock).

1. Panier vide : `getCart()` → aucune ligne, sous-total 0, quantité 0, `isEmpty()`.
2. `add()` d'un nouveau produit : retourne 1 ; la session contient `[uuidRfc4122 => 1]`.
3. `add()` deux fois le même produit : cumul.
4. `add()` au-delà du stock : plafonné au stock ; au-delà de 10 avec stock 50 : plafonné à 10.
5. `add()` produit en rupture : retourne 0, session inchangée.
6. `add()` avec quantité 0 ou négative : `\InvalidArgumentException`.
7. `setQuantity()` : mise à jour ; 0 et négatif retirent la ligne ; plafonnement ; produit inconnu (repository → `null`) retire la ligne et retourne 0.
8. `remove()` d'une ligne présente ; `remove()` d'un absent sans erreur ; `clear()` vide la clé.
9. `getCart()` : totaux de ligne et sous-total exacts en entiers (ex. 2 × 1999 + 1 × 450000 = 453998), `totalQuantity`, ordre d'insertion conservé.
10. `getCart()` nettoyage : clé non-UUID, valeur non entière, valeur `< 1`, produit absent du résultat du repository → retirés de la session, `adjusted = true`.
11. `getCart()` stock baissé → quantité ramenée au stock ; stock 0 → ligne retirée ; `adjusted = true`. Panier intact → `adjusted = false`.
12. `getCart()` appelle `findIndexedByIds()` **une seule fois** (`expects(self::once())`) avec tous les identifiants, et ne l'appelle pas si le panier est vide.
13. `getTotalQuantity()` sans session précédente : 0 et la session n'est pas démarrée (`isStarted()` faux).

**Fonctionnels (si base de test et Foundry `ResetDatabase` disponibles)**

- `ProductRepositoryTest::findIndexedByIds` : retour indexé par RFC 4122, tableau vide sans requête, UUID inconnu ignoré.
- Composants via `InteractsWithLiveComponents` : `AddToCartButtonComponent` → `call('add')` met à jour la session et émet `cart:updated` (`assertComponentEmitEvent`) ; quantité forcée à 999 → plafonnée ; produit en rupture → message « indisponible ». `CartLiveComponent` → `increment` / `decrement` / `remove` / `clear` modifient le rendu (sous-total formaté) ; `productId` invalide → réponse 400. `CartCounterComponent` → affiche le total après `emit('cart:updated')`.
- `CartControllerTest` : `GET /panier` en anonyme → 200, message « panier vide » ; fiche produit → contient le composant d'ajout ; panier conservé après connexion (session migrée).

## Conséquences

- Pas de persistance du panier entre appareils ni après déconnexion ; acceptable pour un démonstrateur.
- Une session est créée dès le premier ajout pour un anonyme (cookie de session) ; les pages sans panier n'en créent pas.
- Le stock affiché au panier est indicatif : la vérification fait foi au checkout (étape 9) et la décrémentation au paiement (étape 10).
- L'étape 9 consommera `CartService::getCart()` (lignes déjà fusionnées et plafonnées) puis `clear()` après création de la commande.
- Libellés en dur en français, à reprendre avec la traduction anglaise.

## Alternatives écartées

- **Panier réservé aux connectés** : frein inutile, et la migration de session rend la conservation à la connexion gratuite.
- **Panier persisté en base (`Order` au statut `cart`)** : contredit le stockage session imposé par CLAUDE.md §4.2 et impose une migration ; le statut `cart` reste celui de la commande créée au checkout.
- **Stocker prix / nom en session** : prix périmés et falsifiables ; tout est relu en base.
- **Lignes ou sous-total en `LiveProp`** : données manipulables côté client (même signées, elles figent un prix périmé) ; le composant panier n'a aucune prop.
- **Prop tableau modifiable `quantities` pour saisie libre** : surface d'entrée plus large et validation plus lourde pour un gain faible face aux boutons « − » / « + ».
- **Compteur mis à jour par événement navigateur + contrôleur Stimulus** : du JavaScript à écrire alors qu'un `#[LiveListener]` suffit.
- **Un `find()` par ligne** : N+1 requêtes ; remplacé par `findIndexedByIds()`.
- **Bouton d'ajout sur chaque carte du catalogue** : reporté (voir §7).
