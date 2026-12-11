<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\AddressFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AccountControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function utilisateurEnBase(User $client): User
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(User::class, $client->getId());
    }

    public function testLesPagesDuCompteRedirigentUnAnonymeVersLaConnexion(): void
    {
        foreach (['/mon-compte', '/mon-compte/profil', '/mon-compte/mot-de-passe', '/mon-compte/adresses'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/connexion', null, $url.' doit être réservé aux clients connectés.');
        }
    }

    public function testLeTableauDeBordAfficheLesTroisDernieresCommandesSeulement(): void
    {
        $moi = UserFactory::createOne();
        $autre = UserFactory::createOne();
        foreach ([11100, 22200, 33300, 44400] as $prix) {
            $produit = ProductFactory::createOne(['priceInCents' => $prix, 'stock' => 5, 'imageFilename' => 'violon.jpg']);
            OrderFactory::new(['customer' => $moi])->withLignes([[$produit, 1]])->withStatut(OrderStatus::PendingPayment)->create();
        }
        $produitAutre = ProductFactory::createOne(['priceInCents' => 99900, 'stock' => 5, 'imageFilename' => 'violon.jpg']);
        OrderFactory::new(['customer' => $autre])->withLignes([[$produitAutre, 1]])->withStatut(OrderStatus::PendingPayment)->create();
        $this->client->loginUser($moi);

        $this->client->request('GET', '/mon-compte');

        self::assertResponseIsSuccessful();
        self::assertCount(3, $this->client->getCrawler()->filter('.account-list li'), 'Trois commandes au plus.');
        $contenu = $this->client->getCrawler()->filter('#titre-commandes')->ancestors()->first()->text();
        self::assertMatchesRegularExpression('/444[,.]00/', $contenu, 'La commande la plus récente doit apparaître.');
        self::assertMatchesRegularExpression('/222[,.]00/', $contenu);
        self::assertDoesNotMatchRegularExpression('/111[,.]00/', $contenu, 'La plus ancienne (4e) ne doit pas apparaître.');
        self::assertDoesNotMatchRegularExpression('/999[,.]00/', $contenu, "La commande d'un autre client ne doit pas apparaître.");
    }

    public function testLeTableauDeBordSansCommandeNiAdresseInviteAEnAjouter(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/mon-compte');

        self::assertSelectorTextContains('main', "Vous n'avez pas encore passé de commande.");
        self::assertSelectorTextContains('main', 'Aucune adresse enregistrée');
    }

    public function testLeTableauDeBordAfficheLAdresseParDefaut(): void
    {
        $moi = UserFactory::createOne();
        AddressFactory::createOne(['owner' => $moi, 'city' => 'Ville-Secondaire']);
        AddressFactory::new(['owner' => $moi, 'city' => 'Ville-Par-Defaut'])->parDefaut()->create();
        $this->client->loginUser($moi);

        $this->client->request('GET', '/mon-compte');

        self::assertSelectorTextContains('main', 'Ville-Par-Defaut');
        self::assertSelectorTextNotContains('main', 'Ville-Secondaire');
    }

    public function testLeTableauDeBordAfficheLesInformationsDuProfil(): void
    {
        $moi = UserFactory::createOne(['email' => 'camille@exemple.test', 'firstName' => 'Camille', 'lastName' => 'Dupont', 'phone' => '+32 2 123 45 67']);
        $this->client->loginUser($moi);

        $this->client->request('GET', '/mon-compte');

        self::assertSelectorTextContains('.account-details', 'camille@exemple.test');
        self::assertSelectorTextContains('.account-details', 'Camille Dupont');
        self::assertSelectorTextContains('.account-details', '+32 2 123 45 67');
    }

    public function testLeProfilEstPreRempliEtEnregistre(): void
    {
        $moi = UserFactory::createOne(['firstName' => 'Camille', 'lastName' => 'Dupont']);
        $this->client->loginUser($moi);
        $crawler = $this->client->request('GET', '/mon-compte/profil');
        self::assertSame('Camille', $crawler->selectButton('Enregistrer')->form()['profile_form[firstName]']->getValue());

        $this->client->submitForm('Enregistrer', [
            'profile_form[firstName]' => '  Louise ',
            'profile_form[lastName]' => 'Martin',
            'profile_form[phone]' => '+32 475 12 34 56',
        ]);

        self::assertResponseRedirects('/mon-compte/profil');
        $enBase = $this->utilisateurEnBase($moi);
        self::assertSame('Louise', $enBase->getFirstName(), 'Le prénom doit être rogné.');
        self::assertSame('Martin', $enBase->getLastName());
        self::assertSame('+32 475 12 34 56', $enBase->getPhone());
    }

    public function testDesChampsVidesEffacentLesValeurs(): void
    {
        $moi = UserFactory::createOne(['firstName' => 'Camille', 'lastName' => 'Dupont', 'phone' => '+32 2 123 45 67']);
        $this->client->loginUser($moi);
        $this->client->request('GET', '/mon-compte/profil');

        $this->client->submitForm('Enregistrer', [
            'profile_form[firstName]' => '',
            'profile_form[lastName]' => '   ',
            'profile_form[phone]' => '',
        ]);

        self::assertResponseRedirects('/mon-compte/profil');
        $enBase = $this->utilisateurEnBase($moi);
        self::assertNull($enBase->getFirstName());
        self::assertNull($enBase->getLastName());
        self::assertNull($enBase->getPhone());
        self::assertNull($enBase->getFullName());
    }

    public function testUnTelephoneInvalideDonne422EtNeModifieRien(): void
    {
        $moi = UserFactory::createOne(['firstName' => 'Camille', 'phone' => '+32 2 123 45 67']);
        $this->client->loginUser($moi);
        $this->client->request('GET', '/mon-compte/profil');

        $this->client->submitForm('Enregistrer', ['profile_form[phone]' => 'pas-un-numero', 'profile_form[firstName]' => 'Pirate']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', "Ce numéro de téléphone n'est pas valide.");
        $enBase = $this->utilisateurEnBase($moi);
        self::assertSame('Camille', $enBase->getFirstName());
        self::assertSame('+32 2 123 45 67', $enBase->getPhone());
    }

    public function testUnPrenomTropLongDonne422(): void
    {
        $moi = UserFactory::createOne();
        $this->client->loginUser($moi);
        $this->client->request('GET', '/mon-compte/profil');
        $formulaire = $this->client->getCrawler()->selectButton('Enregistrer')->form();
        $formulaire->disableValidation();

        $this->client->submit($formulaire, ['profile_form[firstName]' => str_repeat('a', 101)]);

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->utilisateurEnBase($moi)->getFirstName());
    }

    public function testLeProfilNeModifiePasLEmail(): void
    {
        $moi = UserFactory::createOne(['email' => 'camille@exemple.test']);
        $this->client->loginUser($moi);
        $this->client->request('GET', '/mon-compte/profil');

        $this->client->request('POST', '/mon-compte/profil', ['profile_form' => ['firstName' => 'A', 'email' => 'pirate@exemple.test']]);

        self::assertSame('camille@exemple.test', $this->utilisateurEnBase($moi)->getEmail(), "L'e-mail ne se change pas par le profil.");
    }
}
