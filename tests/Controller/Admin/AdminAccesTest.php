<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AdminAccesTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testAnonymeSurAdminEstRedirigeVersLaConnexion(): void
    {
        $this->client->request('GET', '/admin');

        self::assertResponseRedirects('/connexion', null, 'Un anonyme doit être renvoyé vers /connexion.');
    }

    public function testLeSiteAfficheUnLienAdministrationAuxSeulsAdministrateurs(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/admin"]', 'Un administrateur doit trouver un lien vers le back-office dans l\'en-tête.');

        $this->client->loginUser(UserFactory::createOne());
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('a[href="/admin"]', 'Un client ne doit pas voir le lien vers le back-office.');
    }

    public function testAnonymeSurUneUrlCrudEstRedirigeVersLaConnexion(): void
    {
        $this->client->request('GET', '/admin/product');

        self::assertResponseRedirects('/connexion');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function urlsInterditesAuxClients(): iterable
    {
        yield 'dashboard' => ['/admin'];
        yield 'index produits' => ['/admin/product'];
        yield 'index utilisateurs' => ['/admin/user'];
        yield 'index commandes' => ['/admin/order'];
        yield 'création produit' => ['/admin/product/new'];
        yield 'messages de contact' => ['/admin/contact-request'];
    }

    #[DataProvider('urlsInterditesAuxClients')]
    public function testRoleUserRecoitUn403(string $url): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', $url);

        self::assertResponseStatusCodeSame(403, 'Un simple client ne doit pas accéder à '.$url);
    }

    public function testRoleUserRecoitUn403SurLesPagesDOperationDeCommande(): void
    {
        $commande = OrderFactory::new(['customer' => UserFactory::createOne()])->create();
        $this->client->loginUser(UserFactory::createOne());

        foreach (['expedier', 'annuler', 'rembourser', 'note'] as $operation) {
            $this->client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122().'/'.$operation);

            self::assertResponseStatusCodeSame(403, $operation);
        }
    }

    public function testAdminVoitLeTableauDeBord(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        foreach (['a-expedier', 'en-attente', 'chiffre-affaires', 'ruptures', 'messages-non-lus'] as $indicateur) {
            self::assertSelectorExists('[data-indicator="'.$indicateur.'"]', 'Indicateur manquant : '.$indicateur);
        }
        self::assertSelectorExists('.adm-tile svg', 'Les tuiles doivent porter un picto.');
    }

    public function testLeTitreDuTableauDeBordPorteLeNomDeLaMaison(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $this->client->request('GET', '/admin/order');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.sidebar-header, header, body', 'L\'Âme & l\'Archet');
        self::assertSelectorTextNotContains('body', 'Cordes frottées', 'L\'ancien nom ne doit plus apparaître.');
    }

    public function testAdminVoitLesPagesDeProduit(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $produit = ProductFactory::createOne(['name' => 'Violon visible']);
        $this->client->loginUser($admin);
        $id = $produit->getId()->toRfc4122();

        foreach (['/admin/product', '/admin/product/'.$id, '/admin/product/new', '/admin/product/'.$id.'/edit'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful('La page '.$url.' doit s\'afficher.');
        }
    }

    public function testAdminVoitLesPagesUtilisateur(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $autre = UserFactory::createOne();
        $this->client->loginUser($admin);

        foreach (['/admin/user', '/admin/user/'.$autre->getId()->toRfc4122(), '/admin/user/'.$autre->getId()->toRfc4122().'/edit', '/admin/user/'.$admin->getId()->toRfc4122().'/edit'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful('La page '.$url.' doit s\'afficher.');
        }
    }

    public function testAdminVoitLesPagesDeCommande(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $commande = OrderFactory::new(['customer' => UserFactory::createOne()])
            ->withLignes([[ProductFactory::createOne(['priceInCents' => 29900, 'stock' => 5]), 2]])
            ->create();
        $this->client->loginUser($admin);

        $this->client->request('GET', '/admin/order');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', '598,00', 'Le snapshot des lignes doit s\'afficher.');
    }
}
