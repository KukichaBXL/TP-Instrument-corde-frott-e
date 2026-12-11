<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Factory\AddressFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\PanierTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Choix de l'adresse de livraison sur la page de commande (ADR 0007).
 */
final class CheckoutAdresseTest extends WebTestCase
{
    use Factories;
    use PanierTestTrait;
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

    private function produit(): Product
    {
        return ProductFactory::createOne(['name' => 'Violon A', 'priceInCents' => 29900, 'stock' => 5, 'imageFilename' => 'violon.jpg']);
    }

    private function connecterAvecPanier(User $client): Product
    {
        $produit = $this->produit();
        $this->client->loginUser($client);
        $this->remplirPanier($this->client, [[$produit, 1]]);

        return $produit;
    }

    public function testSansAdresseLaPageProposeDEnAjouterUneAvecLeRetourVersLaCommande(): void
    {
        $this->connecterAvecPanier(UserFactory::createOne());

        $crawler = $this->client->request('GET', '/commande');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('a[href="/mon-compte/adresses/nouvelle?retour=commande"]'), 'Un lien « Ajouter une adresse » avec ?retour=commande est attendu.');
        self::assertSelectorNotExists('button:contains("Confirmer la commande")', 'Sans adresse, aucun bouton de confirmation.');
    }

    public function testLAdresseParDefautEstPreselectionnee(): void
    {
        $client = UserFactory::createOne();
        AddressFactory::createOne(['owner' => $client, 'label' => 'Autre']);
        $parDefaut = AddressFactory::new(['owner' => $client, 'label' => 'Domicile'])->parDefaut()->create();
        $this->connecterAvecPanier($client);

        $crawler = $this->client->request('GET', '/commande');

        $coches = $crawler->filter('input[name="checkout_form[address]"][checked]');
        self::assertCount(1, $coches, 'Une seule adresse doit être présélectionnée.');
        self::assertSame((string) $parDefaut->getId(), $coches->attr('value'));
    }

    public function testSeulesLesAdressesDuClientSontProposees(): void
    {
        $client = UserFactory::createOne();
        AddressFactory::new(['owner' => $client, 'city' => 'Ville-Moi'])->parDefaut()->create();
        AddressFactory::createOne(['owner' => UserFactory::createOne(), 'city' => 'Ville-Autre']);
        $this->connecterAvecPanier($client);

        $crawler = $this->client->request('GET', '/commande');

        self::assertCount(1, $crawler->filter('input[name="checkout_form[address]"]'));
        self::assertStringContainsString('Ville-Moi', $crawler->filter('.checkout-address')->text());
        self::assertStringNotContainsString('Ville-Autre', $crawler->filter('.checkout-address')->text());
    }

    public function testLaCommandeCopieLAdresseChoisie(): void
    {
        $client = UserFactory::createOne();
        AddressFactory::new(['owner' => $client, 'city' => 'Bruxelles'])->parDefaut()->create();
        $choisie = AddressFactory::createOne(['owner' => $client, 'city' => 'Liège']);
        $this->connecterAvecPanier($client);
        $crawler = $this->client->request('GET', '/commande');
        $formulaire = $crawler->selectButton('Confirmer la commande')->form();
        $champ = $formulaire['checkout_form[address]'];
        self::assertInstanceOf(ChoiceFormField::class, $champ);
        $champ->select((string) $choisie->getId());

        $this->client->submit($formulaire);

        $commande = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->findOneBy([]);
        self::assertNotNull($commande);
        self::assertSame('Liège', $commande->getShippingAddress()->city);
    }

    public function testUnIdentifiantDAdresseForgeDonne422SansCommande(): void
    {
        $client = UserFactory::createOne();
        AddressFactory::new(['owner' => $client])->parDefaut()->create();
        $etrangere = AddressFactory::createOne(['owner' => UserFactory::createOne()]);
        $this->connecterAvecPanier($client);
        $crawler = $this->client->request('GET', '/commande');
        $formulaire = $crawler->selectButton('Confirmer la commande')->form();
        $formulaire->disableValidation();

        $this->client->submit($formulaire, ['checkout_form[address]' => (string) $etrangere->getId()]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->nombreDeCommandes(), "Une adresse d'un autre client ne doit jamais produire de commande.");
    }

    public function testUnIdentifiantNonUuidDonne422SansCommande(): void
    {
        $client = UserFactory::createOne();
        AddressFactory::new(['owner' => $client])->parDefaut()->create();
        $this->connecterAvecPanier($client);
        $crawler = $this->client->request('GET', '/commande');
        $formulaire = $crawler->selectButton('Confirmer la commande')->form();
        $formulaire->disableValidation();

        $this->client->submit($formulaire, ['checkout_form[address]' => "1' OR '1'='1"]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testUnPostSansAdresseDonne422SansCommande(): void
    {
        $client = UserFactory::createOne();
        AddressFactory::new(['owner' => $client])->parDefaut()->create();
        $this->connecterAvecPanier($client);
        $crawler = $this->client->request('GET', '/commande');
        $jeton = $crawler->filter('input[name="checkout_form[_token]"]')->attr('value');

        $this->client->request('POST', '/commande', ['checkout_form' => ['_token' => $jeton]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.checkout-address', 'Veuillez choisir une adresse de livraison.');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testUnJetonCsrfInvalideDonne422SansCommande(): void
    {
        $client = UserFactory::createOne();
        $adresse = AddressFactory::new(['owner' => $client])->parDefaut()->create();
        $this->connecterAvecPanier($client);

        $this->client->request('POST', '/commande', ['checkout_form' => ['address' => (string) $adresse->getId(), '_token' => 'invalide']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->nombreDeCommandes());
    }
}
