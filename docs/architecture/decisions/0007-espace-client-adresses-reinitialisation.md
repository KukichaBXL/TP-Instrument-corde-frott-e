# 0007 — Espace client, carnet d'adresses, adresse de livraison et réinitialisation du mot de passe

- Date : 2026-12-07
- Statut : accepté le 2026-12-07 (l'utilisateur a validé toutes les recommandations des « Points à trancher »)
- Périmètre : enrichissement « Mon compte complet » choisi par l'utilisateur le 2026-12-07 ; lots 1 et 2 du plan d'implémentation (le back-office est traité par l'ADR 0008)
- Prolonge : ADR 0001 (modèle), 0003 (checkout), 0004 (paiement, emails après commit), 0006 (contact)

## Contexte

Le site doit « s'approcher d'un vrai site ». Points ouverts de `.claude/MEMORY.md` directement concernés :

- aucune adresse de livraison (ADR 0001 et 0003 l'avaient reportée) ;
- audit étape 7 : mot de passe de 8 espaces accepté, email non normalisé, inscription sans vérification d'email, énumération de comptes ;
- aucun moyen pour un client de modifier son email ou son mot de passe, ni de récupérer un mot de passe oublié.

Constats sur le code :

- `User` : `id` UUIDv7, `email` (unique, 180), `roles`, `password`, `createdAt` ; aucun nom, aucun téléphone. Aucun `EquatableInterface` : Symfony compare identifiant et hash du mot de passe au rafraîchissement du jeton (`AbstractToken::hasUserChanged`), donc un changement d'email ou de mot de passe déconnecte les **autres** sessions ; la session courante reste valide car l'entité gérée, déjà modifiée, est resérialisée en fin de requête.
- Collation MariaDB `utf8mb4_unicode_ci` : recherche et unicité de l'email déjà insensibles à la casse ; la normalisation en minuscules est donc cosmétique mais utile pour l'affichage et les exports.
- `RegistrationFormType` : `NotBlank` + `Length(min: 8)` seulement.
- `CheckoutService::placeOrder(User)` crée `new Order($customer)` dans `wrapInTransaction`, puis applique `checkout`.
- `OrderConfirmationMailer` : `schedule()` pendant la transaction, `sendScheduled()` après le commit, `try` sur `\Throwable`, log sans message (ADR 0005).
- `rate_limiter` : seul `contact_form` existe ; `login_throttling` 5 / 15 min.
- Doctrine ORM 3 n'a pas d'embeddable nullable : un embeddable dont toutes les colonnes sont nulles est hydraté en objet aux propriétés nulles, incompatible avec un objet-valeur `readonly` typé non nul.

## Décision

### 1. Profil (`User`)

Nouvelles colonnes sur `user`, toutes nullables (comptes existants) :

| Colonne | Type | Remarque |
|---|---|---|
| `first_name` | VARCHAR(100) NULL | `Assert\Length(max: 100)` |
| `last_name` | VARCHAR(100) NULL | idem |
| `phone` | VARCHAR(30) NULL | `Assert\Regex('/^\+?[0-9 .()-]{6,30}$/')`, facultatif |
| `pending_email` | VARCHAR(180) NULL | adresse en attente de confirmation (§3) |

- `User::setEmail()` applique `mb_strtolower(trim(...))`. Migration : `UPDATE user SET email = LOWER(TRIM(email))` (aucun conflit possible grâce à la collation insensible à la casse).
- `User::getFullName(): ?string` (prénom + nom, `null` si les deux sont vides) pour l'admin, les emails et le préremplissage des adresses.
- Inscription inchangée (email + mot de passe) : le profil se complète ensuite.

### 2. Règle de mot de passe commune

- Contrainte composée `App\Validator\StrongPassword` (`Symfony\Component\Validator\Constraints\Compound`) : `NotBlank`, `Length(min: 10, max: 4096)`, `PasswordStrength(minScore: PasswordStrength::STRENGTH_MEDIUM)` (un mot de passe fait d'espaces ou de répétitions a une entropie trop faible et est refusé).
- Utilisée par l'inscription, le changement de mot de passe et la réinitialisation. Les comptes existants (dont `demo1234` des fixtures) continuent de se connecter : la règle ne s'applique qu'à la saisie d'un nouveau mot de passe. Les fixtures hachent directement et ne passent pas par la validation.
- `NotCompromisedPassword` (appel à l'API Have I Been Pwned) : **non retenu par défaut**, voir « Points à trancher ».

### 3. Espace « Mon compte »

Toutes les routes sous `^/mon-compte` (ajout dans `access_control` : `ROLE_USER`) et contrôleurs en `#[IsGranted('ROLE_USER')]`. Les routes `/mes-commandes` existantes sont **conservées** (liens déjà envoyés par email, tests) et reliées depuis le tableau de bord.

| Méthode | Chemin | Nom | Rôle |
|---|---|---|---|
| GET | `/mon-compte` | `app_account` | tableau de bord : 3 dernières commandes (`OrderRepository::findLatestByCustomer(User, 3)`), adresse par défaut, raccourcis |
| GET, POST | `/mon-compte/profil` | `app_account_profile` | prénom, nom, téléphone |
| GET, POST | `/mon-compte/email` | `app_account_email` | demande de changement d'email |
| GET | `/mon-compte/email/confirmer` | `app_account_email_confirm` | lien signé reçu sur la nouvelle adresse |
| GET, POST | `/mon-compte/mot-de-passe` | `app_account_password` | changement de mot de passe |
| GET | `/mon-compte/adresses` | `app_account_addresses` | carnet d'adresses |
| GET, POST | `/mon-compte/adresses/nouvelle` | `app_account_address_new` | création |
| GET, POST | `/mon-compte/adresses/{id}/modifier` | `app_account_address_edit` | modification |
| POST | `/mon-compte/adresses/{id}/supprimer` | `app_account_address_delete` | CSRF `address_delete_<id>` |
| POST | `/mon-compte/adresses/{id}/par-defaut` | `app_account_address_default` | CSRF `address_default_<id>` |

Contrôleurs minces : `AccountController` (tableau de bord, profil), `AccountSecurityController` (email, mot de passe), `AddressController` ; la logique est dans des services (`App\Service\Account\ProfileUpdater`, `EmailChangeService`, `PasswordChanger`, `App\Service\AddressBook`).

Formulaires : Symfony Forms avec leur CSRF natif ; les DTO de saisie sont des `readonly class` validées (`ProfileData`, `EmailChangeRequest`, `PasswordChangeRequest`) ou l'entité `Address` pour le carnet (formulaire `AddressFormType`).

**Changement de mot de passe** : champs mot de passe actuel (`Symfony\Component\Security\Core\Validator\Constraints\UserPassword`), nouveau mot de passe répété (`StrongPassword`). `PasswordChanger::change()` hache, enregistre, supprime les demandes de réinitialisation en cours de l'utilisateur (§5) et envoie un email de notification « votre mot de passe a été modifié » (après `flush`, `try` sur `\Throwable`, log sans message). Les autres sessions sont déconnectées par le comportement natif (à vérifier par un test fonctionnel).

**Changement d'email** (recommandation, à confirmer) : mot de passe actuel requis (`UserPassword`) + nouvelle adresse.

- `EmailChangeService::request(User, string $newEmail)` : si l'adresse est déjà prise, **rien n'est envoyé** ; sinon `pending_email` est renseigné et un lien signé (`symfonycasts/verify-email-bundle`, `generateSignature('app_account_email_confirm', userId, pendingEmail)`, validité 1 h) est envoyé à la **nouvelle** adresse. Message affiché identique dans les deux cas (« Si cette adresse est disponible, un lien de confirmation vient de lui être envoyé »).
- `EmailChangeService::confirm(User, Request)` : la route exige d'être connecté (sinon connexion puis retour via la cible enregistrée) ; la signature est validée contre l'identifiant **et** le `pending_email` courant ; l'email est remplacé, `pending_email` remis à `null`, une notification part vers l'**ancienne** adresse. `UniqueConstraintViolationException` interceptée (adresse prise entre-temps) → message d'erreur, `pending_email` effacé.
- Usage unique sans table : une fois `pending_email` vidé ou remplacé par une nouvelle demande, la signature ne correspond plus.

**Limiteurs** (nouveaux, `config/packages/rate_limiter.yaml`) :

- `account_credentials` : `sliding_window`, 5 / 15 min, clé = identifiant de l'utilisateur, consommé à chaque soumission des formulaires email et mot de passe (ils vérifient le mot de passe actuel : sinon, force brute hors `login_throttling`) ;
- `password_reset_request` : `sliding_window`, 3 / 15 min, clé = IP (§5).

### 4. Carnet d'adresses et adresse de livraison

**Entité `App\Entity\Address`** (table `address`) :

| Champ | Type | Contraintes |
|---|---|---|
| `id` | UUIDv7 (`uuid`, BINARY(16)) | présent dans les URL : non énumérable |
| `owner` | ManyToOne `User`, NOT NULL, `ON DELETE CASCADE` | index |
| `label` | VARCHAR(50) NULL | « Domicile », « Atelier »… |
| `first_name`, `last_name` | VARCHAR(100) | `NotBlank` |
| `company` | VARCHAR(100) NULL | |
| `line1` | VARCHAR(255) | `NotBlank` |
| `line2` | VARCHAR(255) NULL | |
| `postal_code` | VARCHAR(20) | `NotBlank` |
| `city` | VARCHAR(100) | `NotBlank` |
| `country_code` | CHAR(2) | `Assert\Country` + liste des pays livrés (paramètre `app.shipping_countries`, voir « Points à trancher ») |
| `phone` | VARCHAR(30) NULL | même regex que `User.phone` |
| `is_default` | BOOLEAN, défaut `0` | |
| `created_at` | DATETIME_IMMUTABLE | |

- Adresse par défaut = booléen `is_default`, garanti unique par `App\Service\AddressBook` (et non par une FK `user.default_address_id`, qui créerait un cycle de clés étrangères avec cascade entre `user` et `address`).
- `AddressBook` : `add(User, Address)` (la première adresse devient celle par défaut ; plafond de **10 adresses** par client → refus), `setDefault(Address)` (transaction : `UPDATE address SET is_default = 0 WHERE owner = :u` puis `1` sur la cible), `remove(Address)` (si c'était l'adresse par défaut, la plus récente restante le devient). Aucun appel direct à `setDefault`/`is_default` hors de ce service (test d'architecture).
- `App\Security\Voter\AddressVoter` (`ADDRESS_EDIT`, `ADDRESS_DELETE`) : propriétaire uniquement, 403 sinon (comme `OrderVoter`).
- Suppression physique autorisée : les commandes n'ont **aucune** clé étrangère vers `address` (snapshot, ci-dessous).

**Objet-valeur `App\ValueObject\PostalAddress`** (`final readonly class` : `firstName`, `lastName`, `company`, `line1`, `line2`, `postalCode`, `city`, `countryCode`, `phone`) : `Address::toPostalAddress()`.

**Snapshot dans `Order`** — colonnes nullables (commandes existantes) sur `order`, sans embeddable (cf. contexte) :

`shipping_first_name` VARCHAR(100), `shipping_last_name` VARCHAR(100), `shipping_company` VARCHAR(100), `shipping_line1` VARCHAR(255), `shipping_line2` VARCHAR(255), `shipping_postal_code` VARCHAR(20), `shipping_city` VARCHAR(100), `shipping_country_code` CHAR(2), `shipping_phone` VARCHAR(30), toutes `NULL`.

- Le constructeur devient `new Order(User $customer, PostalAddress $shippingAddress)` : toute nouvelle commande a une adresse ; **aucun setter** (immuable comme `OrderItem`). `Order::getShippingAddress(): ?PostalAddress` reconstruit l'objet (`null` pour les commandes antérieures, affichées « Adresse non renseignée »).
- Pas d'adresse de facturation (voir « Points à trancher »).

**Checkout** :

- `CheckoutService::placeOrder(User $customer, Address $shippingAddress): Order` : avant la transaction, `CheckoutException::invalidAddress()` si l'adresse n'appartient pas au client ; ensuite inchangé (copie `$shippingAddress->toPostalAddress()` dans le constructeur de `Order`).
- `GET /commande` : si le client n'a aucune adresse, lien vers `app_account_address_new` avec `?retour=commande` (liste blanche d'une seule valeur, jamais une URL) ; sinon formulaire `CheckoutFormType` : `EntityType` `Address` en boutons radio, `query_builder` limité aux adresses du client, adresse par défaut présélectionnée. Un identifiant d'adresse forgé n'est pas dans les choix → formulaire invalide (422), aucune commande.
- `POST /commande` (`app_checkout_place`) : le CSRF est désormais celui du formulaire (le jeton `checkout` de `#[IsCsrfTokenValid]` disparaît ; tests à adapter).
- Affichage de l'adresse : `order/show.html.twig`, détail admin (template de champ), email de confirmation (HTML et texte).
- Fixtures : `AddressFactory` (Foundry), une à deux adresses par compte de démo dont une par défaut ; `OrderFactory` passe l'adresse par défaut du client au constructeur.

### 5. Mot de passe oublié

`symfonycasts/reset-password-bundle` (recommandé, à confirmer) :

- Entité `App\Entity\ResetPasswordRequest` (trait du bundle : `selector` VARCHAR(20), `hashed_token` VARCHAR(100), `requested_at`, `expires_at`), `id` entier auto-incrémenté (jamais exposé : l'URL porte le sélecteur), `user` ManyToOne NOT NULL `ON DELETE CASCADE`.
- Configuration : `lifetime: 1800` (30 min), `throttle_limit: 900` (une demande par compte toutes les 15 min), `enable_garbage_collection: true`. Jeton : sélecteur + vérificateur dont seul le HMAC est stocké ; usage unique (`removeResetRequest()` après succès).
- Routes : `GET, POST /mot-de-passe-oublie` (`app_forgot_password_request`), `GET /mot-de-passe-oublie/email-envoye` (`app_check_email`), `GET, POST /reinitialiser-mot-de-passe/{token}` (`app_reset_password`, `token` facultatif : le jeton est rangé en session puis l'URL est rechargée sans lui, pour ne pas fuiter par le `Referer`).
- Réponse identique que le compte existe ou non : toujours redirection vers `app_check_email` (jeton factice `generateFakeResetToken()` si compte inconnu ou demande trop rapprochée). Limiteur `password_reset_request` (IP) consommé avant tout traitement ; au-delà → même page, 429.
- Après réinitialisation : `StrongPassword`, hachage, suppression de toutes les demandes de l'utilisateur, notification « mot de passe modifié », redirection vers `app_login` (pas de connexion automatique). Lien « Mot de passe oublié ? » sur la page de connexion.
- Emails : `templates/emails/reset_password.{html,txt}.twig`, expéditeur `app.mailer_from`, lien absolu.
- Risque résiduel accepté : l'envoi d'email synchrone allonge la réponse quand le compte existe (énumération par mesure du temps, déjà notée à l'audit étape 7). Correction possible plus tard : router `SendEmailMessage` vers le transport `async` (nécessite un worker dans `compose.yaml`).

### 6. Emails transactionnels

Nouveau `App\Mailer\AccountMailer` (notifications de compte) sur le modèle de `OrderConfirmationMailer` : construction et envoi dans un `try` sur `\Throwable`, log sans message d'exception ni adresse. Templates sous `templates/emails/account/`.

### 7. Schéma (agent `migrations`)

- Lot 1 : colonnes `user` (§1, avec normalisation des emails), table `address` (index `owner_id`), colonnes `shipping_*` sur `order`.
- Lot 2 : table `reset_password_request`.

## Alternatives écartées

- **Implémentation maison de la réinitialisation** : mêmes garanties à écrire et à tester (hachage, comparaison à temps constant, expiration, limitation par compte) ; le bundle SymfonyCasts est maintenu, ciblé et documenté.
- **Table de jetons pour le changement d'email** : la signature de `verify-email-bundle` liée au `pending_email` donne l'usage unique et l'expiration sans table.
- **Changement d'email immédiat (mot de passe seul)** : une faute de frappe rend le compte inaccessible et la réinitialisation partirait vers une adresse fausse.
- **FK `user.default_address_id`** : cycle de clés étrangères avec cascades croisées entre `user` et `address`.
- **Embeddable Doctrine pour l'adresse de commande** : pas d'embeddable nullable en ORM 3 (commandes existantes sans adresse).
- **Clé étrangère `order.shipping_address_id`** : une adresse modifiée ou supprimée réécrirait l'historique ; contraire au principe de snapshot (CLAUDE.md §4.1).
- **Déplacer `/mes-commandes` sous `/mon-compte/commandes`** : casse les liens existants pour un gain cosmétique.
- **Saisie de l'adresse directement dans le checkout sans carnet** : demandé explicitement par le périmètre ; le carnet sert aussi au tableau de bord.

## Conséquences

- `Order` exige une `PostalAddress` à la construction : `OrderFactory`, `CheckoutService`, tests de modèle et de checkout à adapter.
- Le point ouvert « pas d'adresse de livraison » est levé pour les nouvelles commandes.
- Les règles de mot de passe se durcissent pour les nouveaux mots de passe ; `demo1234` reste utilisable pour la connexion de démo.
- Deux dépendances Composer en plus (`symfonycasts/reset-password-bundle`, `symfonycasts/verify-email-bundle`), à épingler par `composer.lock`.
- Les autres sessions d'un utilisateur sont fermées après changement d'email ou de mot de passe.
- `PaymentGatewayInterface`, le workflow `order_process` et les montants en centimes ne changent pas.

## Points à trancher (utilisateur)

1. Changement d'email : confirmation par lien envoyé à la nouvelle adresse + notification à l'ancienne (**recommandé**) ou changement immédiat avec mot de passe.
2. Réinitialisation et confirmation d'email : bundles SymfonyCasts (**recommandé**) ou implémentation maison.
3. `NotCompromisedPassword` (appel HTTP à Have I Been Pwned, k-anonymat) : **recommandé : non** pour le bac à sable (aucune dépendance réseau, tests hors ligne), à reconsidérer en préproduction.
4. Longueur minimale du mot de passe : **recommandé 10** + `PasswordStrength` moyen (au lieu de 8).
5. Pays livrés (`app.shipping_countries`) : choix produit. Proposition : France, Belgique, Luxembourg, Suisse, Monaco.
6. Adresse de facturation distincte : **recommandé : non** (pas de facture dans le bac à sable).
7. Vérification de l'email à l'inscription (point d'audit étape 7) : hors périmètre ; peu coûteuse une fois `verify-email-bundle` installé, à ajouter au lot 2 si souhaité.
8. Suppression de compte (RGPD, `Order.customer` en `RESTRICT`) : hors périmètre, reste ouverte.
