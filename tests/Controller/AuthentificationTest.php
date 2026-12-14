<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\UserRepository;
use App\Tests\Support\PanierTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AuthentificationTest extends WebTestCase
{
    use Factories;
    use PanierTestTrait;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function inscrire(string $email, string $mdp, ?string $confirmation = null): void
    {
        $this->client->request('GET', '/inscription');
        self::assertResponseIsSuccessful();
        $this->client->submitForm("S'inscrire", [
            'registration_form[email]' => $email,
            'registration_form[plainPassword][first]' => $mdp,
            'registration_form[plainPassword][second]' => $confirmation ?? $mdp,
        ]);
    }

    private function connecter(string $email, string $mdp): void
    {
        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['_username' => $email, '_password' => $mdp]);
    }

    private function nombreDeComptes(): int
    {
        return self::getContainer()->get(UserRepository::class)->count([]);
    }

    public function testInscriptionReussieCreeLeCompteHacheEtConnecte(): void
    {
        $this->inscrire('nouveau@exemple.test', 'motdepasse-solide-1');

        self::assertResponseRedirects('/');
        $utilisateur = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'nouveau@exemple.test']);
        self::assertInstanceOf(User::class, $utilisateur, 'Le compte doit exister en base.');
        self::assertNotSame('motdepasse-solide-1', $utilisateur->getPassword(), 'Le mot de passe ne doit pas être stocké en clair.');
        self::assertTrue(
            self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($utilisateur, 'motdepasse-solide-1'),
            'Le hash doit correspondre au mot de passe saisi.',
        );
        self::assertSame(['ROLE_USER'], $utilisateur->getRoles());

        $this->client->followRedirect();
        self::assertSelectorTextContains('.nav-user', 'nouveau@exemple.test');
        self::assertSelectorExists('.logout-form', 'L\'utilisateur doit être connecté après l\'inscription.');
    }

    public function testInscriptionAvecEmailDejaPrisEstRefusee(): void
    {
        UserFactory::createOne(['email' => 'pris@exemple.test']);

        $this->inscrire('pris@exemple.test', 'motdepasse-solide-1');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Un compte existe déjà avec cet e-mail.');
        self::assertSame(1, $this->nombreDeComptes(), 'Aucun doublon ne doit être créé.');
    }

    public function testInscriptionAvecMotDePasseTropCourtEstRefusee(): void
    {
        $this->inscrire('court@exemple.test', 'abc');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'au moins 8 caractères');
        self::assertSame(0, $this->nombreDeComptes());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function motsDePasseFaibles(): iterable
    {
        yield 'huit espaces' => ['        '];
        yield 'sept caractères' => ['abcde1!'];
        yield 'répétition' => ['abcdefghijkl'];
    }

    #[DataProvider('motsDePasseFaibles')]
    public function testInscriptionAvecMotDePasseFaibleEstRefusee(string $motDePasse): void
    {
        $this->inscrire('faible@exemple.test', $motDePasse);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->nombreDeComptes(), 'Aucun compte ne doit être créé avec un mot de passe faible.');
    }

    public function testInscriptionNormaliseLEmailEnMinuscules(): void
    {
        $this->inscrire('  Nouveau.Client@Exemple.TEST ', 'motdepasse-solide-1');

        self::assertResponseRedirects('/');
        $utilisateur = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'nouveau.client@exemple.test']);
        self::assertInstanceOf(User::class, $utilisateur, "L'e-mail doit être enregistré en minuscules.");
    }

    public function testUnEmailDejaPrisEnAutreCasseEstRefuse(): void
    {
        UserFactory::createOne(['email' => 'pris@exemple.test']);

        $this->inscrire('PRIS@Exemple.test', 'motdepasse-solide-1');

        self::assertSame(1, $this->nombreDeComptes(), 'Un doublon en casse différente ne doit pas être créé.');
    }

    public function testInscriptionAvecConfirmationDifferenteEstRefusee(): void
    {
        $this->inscrire('diff@exemple.test', 'motdepasse-solide-1', 'autre-chose-123');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'identiques');
        self::assertSame(0, $this->nombreDeComptes());
    }

    #[DataProvider('emailsInvalides')]
    public function testInscriptionAvecEmailInvalideEstRefusee(string $email): void
    {
        $this->client->request('GET', '/inscription');
        // Le champ type="email" est contourné : on poste la valeur brute.
        $formulaire = $this->client->getCrawler()->selectButton("S'inscrire")->form();
        $formulaire->disableValidation();
        $this->client->submit($formulaire, [
            'registration_form[email]' => $email,
            'registration_form[plainPassword][first]' => 'motdepasse-solide-1',
            'registration_form[plainPassword][second]' => 'motdepasse-solide-1',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->nombreDeComptes());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function emailsInvalides(): iterable
    {
        yield 'sans arobase' => ['pas-un-email'];
    }

    /**
     * BUG REVELE : un e-mail vide donne une erreur 500 au lieu d'une erreur de validation 422
     * (`User::setEmail(string)` reçoit `null`, le formulaire n'a pas `empty_data` et l'entité est hydratée avant la validation).
     */
    public function testInscriptionAvecEmailVideEstRefusee(): void
    {
        $this->client->catchExceptions(true);
        $this->client->request('GET', '/inscription');
        $formulaire = $this->client->getCrawler()->selectButton("S'inscrire")->form();
        $formulaire->disableValidation();
        $this->client->submit($formulaire, [
            'registration_form[email]' => '',
            'registration_form[plainPassword][first]' => 'motdepasse-solide-1',
            'registration_form[plainPassword][second]' => 'motdepasse-solide-1',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->nombreDeComptes());
    }

    public function testInscriptionSansJetonCsrfEstRefusee(): void
    {
        $this->client->request('POST', '/inscription', ['registration_form' => [
            'email' => 'csrf@exemple.test',
            'plainPassword' => ['first' => 'motdepasse-solide-1', 'second' => 'motdepasse-solide-1'],
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->nombreDeComptes(), 'Sans jeton CSRF aucun compte ne doit être créé.');
    }

    public function testConnexionReussie(): void
    {
        UserFactory::createOne(['email' => 'client@exemple.test']);

        $this->connecter('client@exemple.test', UserFactory::MOT_DE_PASSE_DEMO);

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.nav-user', 'client@exemple.test');
    }

    public function testConnexionAvecMauvaisMotDePasseEchoue(): void
    {
        UserFactory::createOne(['email' => 'client@exemple.test']);

        $this->connecter('client@exemple.test', 'mauvais-mot-de-passe');

        self::assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'Identifiants invalides.');
        self::assertSelectorNotExists('.logout-form', 'Aucune session authentifiée ne doit exister après un échec.');
    }

    public function testConnexionAvecCompteInconnuDonneLeMemeMessage(): void
    {
        $this->connecter('fantome@exemple.test', 'motdepasse-solide-1');

        self::assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'Identifiants invalides.');
    }

    public function testConnexionSansJetonCsrfEstRefusee(): void
    {
        UserFactory::createOne(['email' => 'client@exemple.test']);

        $this->client->request('POST', '/connexion', ['_username' => 'client@exemple.test', '_password' => UserFactory::MOT_DE_PASSE_DEMO]);

        self::assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        self::assertSelectorNotExists('.logout-form', 'Une connexion sans jeton CSRF doit échouer.');
    }

    public function testUnUtilisateurConnecteEstRedirigeDepuisLaConnexionEtLInscription(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/connexion');
        self::assertResponseRedirects('/');

        $this->client->request('GET', '/inscription');
        self::assertResponseRedirects('/');
    }

    public function testLaDeconnexionParPostDeconnecteEtVideLePanier(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5, 'imageFilename' => 'violon.jpg']);
        $this->client->loginUser(UserFactory::createOne());
        $this->remplirPanier($this->client, [[$produit, 2]]);

        $crawler = $this->client->request('GET', '/catalogue');
        self::assertCount(1, $crawler->filter('.logout-form'), 'Le formulaire de déconnexion doit être affiché.');
        $this->client->submit($crawler->filter('.logout-form')->form());

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorNotExists('.logout-form', 'L\'utilisateur doit être déconnecté.');
        self::assertSame([], $this->lirePanier($this->client), 'Le panier doit être vidé à la déconnexion.');

        $this->client->request('GET', '/mes-commandes');
        self::assertResponseRedirects('/connexion', null, 'Après déconnexion, les pages protégées doivent être refusées.');
    }

    public function testLaDeconnexionEnGetEstRefusee(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/deconnexion');

        self::assertResponseStatusCodeSame(405);
    }

    public function testLaDeconnexionSansJetonCsrfNeDeconnectePas(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('POST', '/deconnexion');
        $this->client->request('GET', '/mes-commandes');

        self::assertResponseIsSuccessful('Sans jeton CSRF valide, la session doit rester ouverte.');
    }

    #[DataProvider('pagesProtegees')]
    public function testUnAnonymeEstRedirigeVersLaConnexion(string $url): void
    {
        $this->client->request('GET', $url);

        self::assertResponseRedirects('/connexion', null, \sprintf('%s doit exiger une connexion.', $url));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesProtegees(): iterable
    {
        yield 'commande' => ['/commande'];
        yield 'mes commandes' => ['/mes-commandes'];
        yield 'paiement' => ['/paiement/018f0000-0000-7000-8000-000000000000'];
        yield 'administration' => ['/admin'];
    }

    public function testUnRoleUserNAccedePasALAdministration(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }

    public function testUnAdministrateurAccedeALAdministration(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful('Le tableau de bord s\'affiche pour un administrateur.');
    }
}
