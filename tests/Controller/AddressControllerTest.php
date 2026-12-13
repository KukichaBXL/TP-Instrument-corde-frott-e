<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Address;
use App\Entity\User;
use App\Factory\AddressFactory;
use App\Factory\UserFactory;
use App\Repository\AddressRepository;
use App\Service\AddressBook;
use App\Tests\Support\AdminTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AddressControllerTest extends WebTestCase
{
    use AdminTestTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function nombreDAdresses(?User $client = null): int
    {
        $depot = self::getContainer()->get(AddressRepository::class);

        return null === $client ? $depot->count([]) : $depot->countByOwner($client);
    }

    private function adresseEnBase(string $id): ?Address
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Address::class, $id);
    }

    /**
     * @param array<string, string> $surcharge
     *
     * @return array<string, string>
     */
    private function saisie(array $surcharge = []): array
    {
        return $surcharge + [
            'address_form[label]' => 'Domicile',
            'address_form[firstName]' => 'Camille',
            'address_form[lastName]' => 'Dupont',
            'address_form[line1]' => '8, rue Haute',
            'address_form[postalCode]' => '1000',
            'address_form[city]' => 'Bruxelles',
            'address_form[countryCode]' => 'BE',
        ];
    }

    public function testUnAnonymeEstRedirigeVersLaConnexion(): void
    {
        foreach (['/mon-compte/adresses', '/mon-compte/adresses/nouvelle'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/connexion', null, $url.' doit rediriger un anonyme vers la connexion.');
        }
    }

    public function testLaListeNAffichePasLesAdressesDesAutresClients(): void
    {
        $moi = UserFactory::createOne();
        AddressFactory::createOne(['owner' => $moi, 'city' => 'Bruxelles-Moi']);
        AddressFactory::createOne(['owner' => UserFactory::createOne(), 'city' => 'Ville-Autre']);

        $this->client->loginUser($moi);
        $this->client->request('GET', '/mon-compte/adresses');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Bruxelles-Moi');
        self::assertSelectorTextNotContains('main', 'Ville-Autre');
    }

    public function testCreationValideEnregistreLAdresseEtLaRendParDefautSiCEstLaPremiere(): void
    {
        $moi = UserFactory::createOne();
        $this->client->loginUser($moi);

        $this->client->request('GET', '/mon-compte/adresses/nouvelle');
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Enregistrer', $this->saisie());

        self::assertResponseRedirects('/mon-compte/adresses');
        $adresses = self::getContainer()->get(AddressRepository::class)->findByOwner($moi);
        self::assertCount(1, $adresses);
        self::assertTrue($adresses[0]->isDefault(), 'La première adresse doit être celle par défaut.');
        self::assertSame('Bruxelles', $adresses[0]->getCity());
    }

    public function testLeFormulaireDeCreationEstPreRempliAvecLeProfil(): void
    {
        $moi = UserFactory::createOne(['firstName' => 'Camille', 'lastName' => 'Dupont', 'phone' => '+32 2 123 45 67']);
        $this->client->loginUser($moi);

        $crawler = $this->client->request('GET', '/mon-compte/adresses/nouvelle');

        $formulaire = $crawler->selectButton('Enregistrer')->form();
        self::assertSame('Camille', $formulaire['address_form[firstName]']->getValue());
        self::assertSame('Dupont', $formulaire['address_form[lastName]']->getValue());
        self::assertSame('+32 2 123 45 67', $formulaire['address_form[phone]']->getValue());
    }

    public function testUnPaysHorsListeEstRefuse(): void
    {
        $this->client->loginUser(UserFactory::createOne());
        $crawler = $this->client->request('GET', '/mon-compte/adresses/nouvelle');
        $formulaire = $crawler->selectButton('Enregistrer')->form();
        $formulaire->disableValidation();

        $this->client->submit($formulaire, $this->saisie(['address_form[countryCode]' => 'US']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Nous ne livrons pas ce pays.');
        self::assertSame(0, $this->nombreDAdresses(), 'Aucune adresse ne doit être créée avec un pays non livré.');
    }

    public function testLeSelecteurDePaysNeProposeQueLesPaysLivres(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $crawler = $this->client->request('GET', '/mon-compte/adresses/nouvelle');

        $codes = $crawler->filter('select[name="address_form[countryCode]"] option')->each(static fn ($o): string => $o->attr('value') ?? '');
        $codes = array_values(array_filter($codes, static fn (string $c): bool => '' !== $c));
        sort($codes);
        self::assertSame(['BE', 'CH', 'FR', 'LU', 'MC'], $codes);
    }

    public function testDesChampsObligatoiresVidesDonnentUneErreur422(): void
    {
        $this->client->loginUser(UserFactory::createOne());
        $this->client->request('GET', '/mon-compte/adresses/nouvelle');

        $this->client->submitForm('Enregistrer', $this->saisie(['address_form[line1]' => '', 'address_form[city]' => '']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', "Veuillez indiquer l'adresse.");
        self::assertSelectorTextContains('main', 'Veuillez indiquer la ville.');
        self::assertSame(0, $this->nombreDAdresses());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function valeursDeRetour(): iterable
    {
        yield 'valeur exacte' => ['?retour=commande', '/commande'];
        yield 'absent' => ['', '/mon-compte/adresses'];
        yield 'casse différente' => ['?retour=Commande', '/mon-compte/adresses'];
        yield 'suffixe' => ['?retour=commande2', '/mon-compte/adresses'];
        yield 'URL externe' => ['?retour=https://evil.example/', '/mon-compte/adresses'];
        yield 'chemin' => ['?retour=/commande', '/mon-compte/adresses'];
    }

    #[DataProvider('valeursDeRetour')]
    public function testLeRetourNeRedirigeVersLaCommandeQuePourLaValeurExacte(string $query, string $destination): void
    {
        $this->client->loginUser(UserFactory::createOne());
        $this->client->request('GET', '/mon-compte/adresses/nouvelle'.$query);
        self::assertResponseIsSuccessful();

        $this->client->submitForm('Enregistrer', $this->saisie());

        self::assertResponseRedirects($destination);
    }

    public function testUnParametreRetourTableauDonne400EtNonUneErreurServeur(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/mon-compte/adresses/nouvelle?retour[]=commande');

        self::assertResponseStatusCodeSame(400);
    }

    public function testAvecDixAdressesLaCreationAfficheUnAvertissementEtRedirige(): void
    {
        $moi = UserFactory::createOne();
        for ($i = 0; $i < AddressBook::MAX_ADDRESSES; ++$i) {
            AddressFactory::createOne(['owner' => $moi]);
        }
        $this->client->loginUser($moi);
        $this->client->request('GET', '/mon-compte/adresses/nouvelle');

        $this->client->submitForm('Enregistrer', $this->saisie());

        self::assertResponseRedirects('/mon-compte/adresses');
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Vous ne pouvez pas enregistrer plus de 10 adresses');
        self::assertSame(10, $this->nombreDAdresses($moi), 'Aucune onzième adresse ne doit être créée.');
    }

    public function testLaListeAvecDixAdressesNeProposePlusDAjouter(): void
    {
        $moi = UserFactory::createOne();
        for ($i = 0; $i < AddressBook::MAX_ADDRESSES; ++$i) {
            AddressFactory::createOne(['owner' => $moi]);
        }
        $this->client->loginUser($moi);

        $crawler = $this->client->request('GET', '/mon-compte/adresses');

        self::assertCount(0, $crawler->filter('a[href="/mon-compte/adresses/nouvelle"]'));
        self::assertSelectorTextContains('main', 'maximum de 10 adresses');
    }

    public function testLeProprietaireModifieSonAdresse(): void
    {
        $moi = UserFactory::createOne();
        $adresse = AddressFactory::createOne(['owner' => $moi, 'city' => 'Bruxelles']);
        $this->client->loginUser($moi);

        $this->client->request('GET', '/mon-compte/adresses/'.$adresse->getId()->toRfc4122().'/modifier');
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Enregistrer', ['address_form[city]' => 'Anvers']);

        self::assertResponseRedirects('/mon-compte/adresses');
        self::assertSame('Anvers', $this->adresseEnBase($adresse->getId()->toRfc4122())->getCity());
    }

    public function testUnAutreClientNePeutNiVoirNiModifierLAdresse(): void
    {
        $adresse = AddressFactory::createOne(['owner' => UserFactory::createOne(), 'city' => 'Bruxelles']);
        $this->client->loginUser(UserFactory::createOne());
        $url = '/mon-compte/adresses/'.$adresse->getId()->toRfc4122().'/modifier';

        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', $url, ['address_form' => ['city' => 'Piratée']]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('Bruxelles', $this->adresseEnBase($adresse->getId()->toRfc4122())->getCity());
    }

    public function testUneAdresseInexistanteDonne404(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/mon-compte/adresses/01900000-0000-7000-8000-000000000000/modifier');

        self::assertResponseStatusCodeSame(404);
    }

    public function testLeProprietaireSupprimeSonAdresseAvecLeJetonDeLaPage(): void
    {
        $moi = UserFactory::createOne();
        $adresse = AddressFactory::new(['owner' => $moi])->parDefaut()->create();
        $id = $adresse->getId()->toRfc4122();
        $this->client->loginUser($moi);
        $this->client->request('GET', '/mon-compte/adresses');

        $this->client->submitForm('Supprimer');

        self::assertResponseRedirects('/mon-compte/adresses');
        self::assertNull($this->adresseEnBase($id), "L'adresse doit être supprimée.");
    }

    public function testLeProprietaireChoisitUneAdresseParDefautAvecLeJetonDeLaPage(): void
    {
        $moi = UserFactory::createOne();
        AddressFactory::new(['owner' => $moi, 'city' => 'Bruxelles'])->parDefaut()->create();
        $autre = AddressFactory::createOne(['owner' => $moi, 'city' => 'Liège']);
        $this->client->loginUser($moi);
        $this->client->request('GET', '/mon-compte/adresses');

        $this->client->submitForm('Définir par défaut');

        self::assertResponseRedirects('/mon-compte/adresses');
        self::assertTrue($this->adresseEnBase($autre->getId()->toRfc4122())->isDefault());
        self::assertSame('Liège', self::getContainer()->get(AddressRepository::class)->findDefaultByOwner($this->adresseEnBase($autre->getId()->toRfc4122())->getOwner())->getCity());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function actionsAJeton(): iterable
    {
        yield 'suppression' => ['supprimer', 'address_delete_'];
        yield 'adresse par défaut' => ['par-defaut', 'address_default_'];
    }

    #[DataProvider('actionsAJeton')]
    public function testUnJetonCsrfInvalideNeModifieRien(string $action, string $prefixeJeton): void
    {
        $moi = UserFactory::createOne();
        $adresse = AddressFactory::createOne(['owner' => $moi]);
        $id = $adresse->getId()->toRfc4122();
        $this->client->loginUser($moi);

        $this->client->request('POST', '/mon-compte/adresses/'.$id.'/'.$action, ['_token' => 'jeton-invalide']);

        // Comme le checkout et les transitions admin, un jeton CSRF invalide est traité comme une
        // erreur d'authentification : redirection vers la connexion (et non un 403).
        self::assertResponseRedirects('/connexion', null, 'Constat : un jeton invalide renvoie vers /connexion.');
        $enBase = $this->adresseEnBase($id);
        self::assertNotNull($enBase, "L'adresse ne doit pas être supprimée avec un jeton invalide.");
        self::assertFalse($enBase->isDefault(), "L'adresse ne doit pas devenir par défaut avec un jeton invalide.");
    }

    #[DataProvider('actionsAJeton')]
    public function testSansJetonCsrfRienNEstModifie(string $action, string $prefixeJeton): void
    {
        $moi = UserFactory::createOne();
        $adresse = AddressFactory::createOne(['owner' => $moi]);
        $this->client->loginUser($moi);

        $this->client->request('POST', '/mon-compte/adresses/'.$adresse->getId()->toRfc4122().'/'.$action);

        self::assertNotNull($this->adresseEnBase($adresse->getId()->toRfc4122()));
        self::assertFalse($this->adresseEnBase($adresse->getId()->toRfc4122())->isDefault());
    }

    #[DataProvider('actionsAJeton')]
    public function testUnAutreClientNePeutAgirSurLAdresseMemeAvecUnJetonValide(string $action, string $prefixeJeton): void
    {
        $adresse = AddressFactory::new(['owner' => UserFactory::createOne()])->parDefaut()->create();
        $id = $adresse->getId()->toRfc4122();
        $this->client->loginUser(UserFactory::createOne());
        $this->injecterJeton($this->client, $prefixeJeton.$id, 'bon-jeton');

        $this->client->request('POST', '/mon-compte/adresses/'.$id.'/'.$action, ['_token' => 'bon-jeton']);

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->adresseEnBase($id), "L'adresse d'un autre client ne doit pas être supprimée.");
    }

    #[DataProvider('actionsAJeton')]
    public function testUnAnonymeEstRedirigeVersLaConnexionSurLesActionsPost(string $action, string $prefixeJeton): void
    {
        $adresse = AddressFactory::createOne(['owner' => UserFactory::createOne()]);

        $this->client->request('POST', '/mon-compte/adresses/'.$adresse->getId()->toRfc4122().'/'.$action, ['_token' => 'x']);

        self::assertResponseRedirects('/connexion');
        self::assertNotNull($this->adresseEnBase($adresse->getId()->toRfc4122()));
    }

    public function testLesActionsDeModificationRefusentLaMethodeGet(): void
    {
        $moi = UserFactory::createOne();
        $adresse = AddressFactory::createOne(['owner' => $moi]);
        $this->client->loginUser($moi);

        foreach (['supprimer', 'par-defaut'] as $action) {
            $this->client->request('GET', '/mon-compte/adresses/'.$adresse->getId()->toRfc4122().'/'.$action);
            self::assertResponseStatusCodeSame(405, $action.' en GET doit être refusé.');
        }
    }
}
