<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\AddressFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CommandeSansAdresseTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Affichage de l'adresse de livraison figée : fiche commande du client et détail du back-office.
 */
final class AdresseDeLivraisonAffichageTest extends WebTestCase
{
    use CommandeSansAdresseTestTrait;
    use Factories;
    use ResetDatabase;

    private const string CHARGE_HOSTILE = '<script>alert("xss")</script>';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function commande(string $rue = '8, rue Haute'): Order
    {
        $client = UserFactory::createOne();
        $adresse = AddressFactory::createOne([
            'owner' => $client,
            'firstName' => 'Camille',
            'lastName' => 'Dupont',
            'company' => 'Quatuor des Marolles',
            'line1' => $rue,
            'postalCode' => '1000',
            'city' => 'Bruxelles',
            'countryCode' => 'BE',
            'phone' => '+32 2 123 45 67',
        ]);
        $produit = ProductFactory::createOne(['stock' => 5, 'imageFilename' => 'violon.jpg']);

        return OrderFactory::new(['customer' => $client])->livreeA($adresse)->withLignes([[$produit, 1]])->withStatut(OrderStatus::PendingPayment)->create();
    }

    public function testLaFicheDeLaCommandeAfficheLAdresseDeLivraison(): void
    {
        $commande = $this->commande();
        $this->client->loginUser($commande->getCustomer());

        $this->client->request('GET', '/mes-commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.order-address', 'Camille Dupont');
        self::assertSelectorTextContains('.order-address', 'Quatuor des Marolles');
        self::assertSelectorTextContains('.order-address', '8, rue Haute');
        self::assertSelectorTextContains('.order-address', '1000 Bruxelles');
        self::assertSelectorTextContains('.order-address', 'Belgique');
        self::assertSelectorTextContains('.order-address', '+32 2 123 45 67');
        self::assertSelectorTextNotContains('.order-address', 'Adresse non renseignée');
    }

    public function testLaFicheEchappeUneAdresseMalveillante(): void
    {
        $commande = $this->commande(self::CHARGE_HOSTILE);
        $this->client->loginUser($commande->getCustomer());

        $this->client->request('GET', '/mes-commandes/'.$commande->getId()->toRfc4122());

        $contenu = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString(self::CHARGE_HOSTILE, $contenu, 'Le HTML de l\'adresse ne doit pas être interprété.');
        self::assertStringContainsString('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', $contenu);
    }

    public function testUneAncienneCommandeAfficheLaMentionAdresseNonRenseignee(): void
    {
        $commande = $this->commande();
        $idClient = $commande->getCustomer()->getId();
        $this->effacerAdresseDeLivraison($commande);
        $this->client->loginUser(self::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class)->find(User::class, $idClient));

        $this->client->request('GET', '/mes-commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.order-address', 'Adresse non renseignée');
    }

    public function testLeDetailAdminAfficheLAdresseDeLivraison(): void
    {
        $commande = $this->commande();
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $this->client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $contenu = (string) $this->client->getResponse()->getContent();
        foreach (['Camille Dupont', 'Quatuor des Marolles', '8, rue Haute', '1000 Bruxelles', 'Belgique', '+32 2 123 45 67'] as $attendu) {
            self::assertStringContainsString($attendu, $contenu, 'Le détail admin doit afficher : '.$attendu);
        }
    }

    public function testLeDetailAdminEchappeUneAdresseMalveillante(): void
    {
        $commande = $this->commande(self::CHARGE_HOSTILE);
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $this->client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());

        $contenu = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString(self::CHARGE_HOSTILE, $contenu);
        self::assertStringContainsString('&lt;script&gt;', $contenu);
    }

    public function testLeDetailAdminIndiqueQuUneAncienneCommandeNAPasDAdresse(): void
    {
        $commande = $this->commande();
        $this->effacerAdresseDeLivraison($commande);
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $this->client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Adresse non renseignée');
    }
}
