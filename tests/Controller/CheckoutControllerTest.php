<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\AddressFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\CartService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CheckoutControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function nombreDeCommandes(): int
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->count([]);
    }

    /**
     * Connecte le client puis place des produits dans le panier de sa session.
     *
     * @param array<string, int> $quantites uuid RFC 4122 du produit => quantité
     */
    private function connecterAvecPanier(User $user, array $quantites): void
    {
        $this->client->loginUser($user);
        $cookie = $this->client->getCookieJar()->get('MOCKSESSID');
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->setId($cookie->getValue());
        $session->start();
        $session->set(CartService::SESSION_KEY, $quantites);
        $session->save();
    }

    private function produit(): Product
    {
        return ProductFactory::createOne(['name' => 'Violon A', 'priceInCents' => 29900, 'stock' => 5, 'imageFilename' => 'violon.jpg']);
    }

    public function testUnAnonymeEstRedirigeVersLaConnexion(): void
    {
        $this->client->request('GET', '/commande');

        self::assertResponseRedirects('/connexion', null, 'Un anonyme doit être renvoyé vers la connexion.');
    }

    public function testUnPanierVideRedirigeVersLePanier(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/commande');

        self::assertResponseRedirects('/panier');
    }

    public function testCommandeAvecJetonValideCreeLaCommandeEtRedirige(): void
    {
        $produit = $this->produit();
        $client = UserFactory::createOne();
        AddressFactory::new(['owner' => $client])->parDefaut()->create();
        $this->connecterAvecPanier($client, [$produit->getId()->toRfc4122() => 2]);

        $crawler = $this->client->request('GET', '/commande');
        self::assertResponseIsSuccessful("Le récapitulatif doit s'afficher.");

        $this->client->submit($crawler->selectButton('Confirmer la commande')->form());

        self::assertSame(1, $this->nombreDeCommandes());
        $commande = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->findOneBy([]);
        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        self::assertSame(59800, $commande->getTotalInCents());
        self::assertResponseRedirects('/paiement/'.$commande->getId()->toRfc4122());

        $this->client->followRedirect();
        self::assertResponseRedirects('/paiement-factice/'.$commande->getId()->toRfc4122());

        $this->client->followRedirect();
        self::assertResponseIsSuccessful('L\'écran de paiement doit s\'afficher.');
    }

    public function testJetonInvalideNeCreeAucuneCommande(): void
    {
        $produit = $this->produit();
        $client = UserFactory::createOne();
        $adresse = AddressFactory::new(['owner' => $client])->parDefaut()->create();
        $this->connecterAvecPanier($client, [$produit->getId()->toRfc4122() => 1]);

        $this->client->request('POST', '/commande', ['checkout_form' => ['address' => (string) $adresse->getId(), '_token' => 'jeton-invalide']]);

        // Le jeton CSRF est celui du formulaire : invalide, il rend le formulaire invalide (422).
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée avec un jeton invalide.');
    }

    public function testSansJetonNeCreeAucuneCommande(): void
    {
        $produit = $this->produit();
        $this->connecterAvecPanier(UserFactory::createOne(), [$produit->getId()->toRfc4122() => 1]);

        $this->client->request('POST', '/commande');

        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée sans jeton.');
    }

    public function testDoublePostNeCreeQuUneSeuleCommande(): void
    {
        $produit = $this->produit();
        $client = UserFactory::createOne();
        AddressFactory::new(['owner' => $client])->parDefaut()->create();
        $this->connecterAvecPanier($client, [$produit->getId()->toRfc4122() => 1]);
        $crawler = $this->client->request('GET', '/commande');
        $formulaire = $crawler->selectButton('Confirmer la commande')->form();

        $this->client->submit($formulaire);
        $this->client->submit($formulaire);

        self::assertSame(1, $this->nombreDeCommandes(), 'Le second POST ne doit pas créer de commande.');
        self::assertResponseRedirects('/panier', null, 'Le second POST doit renvoyer vers le panier (vide).');
    }
}
