<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Address;
use App\Entity\User;
use App\Exception\AddressBookException;
use App\Factory\AddressFactory;
use App\Factory\UserFactory;
use App\Repository\AddressRepository;
use App\Service\AddressBook;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AddressBookTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private AddressBook $carnet;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->carnet = self::getContainer()->get(AddressBook::class);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    private function nouvelleAdresse(User $client, string $ville = 'Bruxelles'): Address
    {
        return (new Address($client))
            ->setFirstName('Camille')
            ->setLastName('Dupont')
            ->setLine1('8, rue Haute')
            ->setPostalCode('1000')
            ->setCity($ville)
            ->setCountryCode('BE');
    }

    /**
     * Relit les adresses du client depuis la base (identity map vidée) : défaut d'abord, puis plus récentes.
     *
     * @return list<Address>
     */
    private function enBase(User $client): array
    {
        $idClient = $client->getId();
        $this->em->clear();

        return self::getContainer()->get(AddressRepository::class)->findByOwner($this->em->find(User::class, $idClient));
    }

    /**
     * @return list<string> villes des adresses par défaut
     */
    private function villesParDefaut(User $client): array
    {
        return array_values(array_map(
            static fn (Address $a): string => $a->getCity(),
            array_filter($this->enBase($client), static fn (Address $a): bool => $a->isDefault()),
        ));
    }

    public function testLaPremiereAdresseDevientCelleParDefaut(): void
    {
        $client = UserFactory::createOne();

        $this->carnet->add($client, $this->nouvelleAdresse($client, 'Bruxelles'));

        $adresses = $this->enBase($client);
        self::assertCount(1, $adresses);
        self::assertTrue($adresses[0]->isDefault(), 'La première adresse du client doit être celle par défaut.');
    }

    public function testLesAdressesSuivantesNeSontPasParDefaut(): void
    {
        $client = UserFactory::createOne();
        $this->carnet->add($client, $this->nouvelleAdresse($client, 'Bruxelles'));

        $this->carnet->add($client, $this->nouvelleAdresse($client, 'Liège'));

        self::assertSame(['Bruxelles'], $this->villesParDefaut($client), 'Seule la première adresse reste par défaut.');
    }

    public function testSetDefaultNeLaisseQuUneSeuleAdresseParDefaut(): void
    {
        $client = UserFactory::createOne();
        $premiere = $this->nouvelleAdresse($client, 'Bruxelles');
        $deuxieme = $this->nouvelleAdresse($client, 'Liège');
        $troisieme = $this->nouvelleAdresse($client, 'Namur');
        foreach ([$premiere, $deuxieme, $troisieme] as $adresse) {
            $this->carnet->add($client, $adresse);
        }

        $this->carnet->setDefault($troisieme);
        self::assertSame(['Namur'], $this->villesParDefaut($client));

        $this->carnet->setDefault($this->enBase($client)[1]);
        self::assertCount(1, $this->villesParDefaut($client), 'Après chaque changement, une seule adresse est par défaut.');
    }

    public function testSetDefaultNeToucheQueLesAdressesDuProprietaire(): void
    {
        $moi = UserFactory::createOne();
        $autre = UserFactory::createOne();
        AddressFactory::new(['owner' => $moi, 'city' => 'Bruxelles'])->parDefaut()->create();
        AddressFactory::new(['owner' => $autre, 'city' => 'Paris'])->parDefaut()->create();
        $secondeAdresse = AddressFactory::createOne(['owner' => $moi, 'city' => 'Liège']);

        $this->carnet->setDefault($secondeAdresse);

        self::assertSame(['Liège'], $this->villesParDefaut($moi));
        self::assertSame(['Paris'], $this->villesParDefaut($autre), "L'adresse par défaut d'un autre client ne doit pas changer.");
    }

    public function testLePlafondDeDixAdressesLeveUneExceptionSansEcriture(): void
    {
        $client = UserFactory::createOne();
        for ($i = 0; $i < AddressBook::MAX_ADDRESSES; ++$i) {
            $this->carnet->add($client, $this->nouvelleAdresse($client, 'Ville '.$i));
        }

        try {
            $this->carnet->add($client, $this->nouvelleAdresse($client, 'Onzième'));
            self::fail('Une AddressBookException était attendue au-delà de 10 adresses.');
        } catch (AddressBookException $exception) {
            self::assertStringContainsString('10 adresses', $exception->getMessage());
        }

        self::assertCount(10, $this->enBase($client), 'Aucune onzième adresse ne doit être écrite.');
    }

    public function testLePlafondEstParClientEtNonGlobal(): void
    {
        $plein = UserFactory::createOne();
        for ($i = 0; $i < AddressBook::MAX_ADDRESSES; ++$i) {
            AddressFactory::createOne(['owner' => $plein]);
        }
        $autre = UserFactory::createOne();

        $this->carnet->add($autre, $this->nouvelleAdresse($autre));

        self::assertCount(1, $this->enBase($autre));
    }

    public function testSupprimerLAdresseParDefautPromeutLaPlusRecente(): void
    {
        $client = UserFactory::createOne();
        $ancienne = $this->nouvelleAdresse($client, 'Bruxelles');
        $intermediaire = $this->nouvelleAdresse($client, 'Liège');
        $recente = $this->nouvelleAdresse($client, 'Namur');
        foreach ([$ancienne, $intermediaire, $recente] as $adresse) {
            $this->carnet->add($client, $adresse);
        }
        self::assertTrue($ancienne->isDefault());

        $this->carnet->remove($ancienne);

        self::assertSame(['Namur'], $this->villesParDefaut($client), 'La plus récente des adresses restantes devient celle par défaut.');
        self::assertCount(2, $this->enBase($client));
    }

    public function testSupprimerLaDerniereAdresseLaisseLeCarnetVide(): void
    {
        $client = UserFactory::createOne();
        $seule = $this->nouvelleAdresse($client);
        $this->carnet->add($client, $seule);

        $this->carnet->remove($seule);

        self::assertSame([], $this->enBase($client));
    }

    public function testSupprimerUneAdresseNonParDefautNeChangeRien(): void
    {
        $client = UserFactory::createOne();
        $parDefaut = $this->nouvelleAdresse($client, 'Bruxelles');
        $autre = $this->nouvelleAdresse($client, 'Liège');
        $troisieme = $this->nouvelleAdresse($client, 'Namur');
        foreach ([$parDefaut, $autre, $troisieme] as $adresse) {
            $this->carnet->add($client, $adresse);
        }

        $this->carnet->remove($troisieme);

        self::assertSame(['Bruxelles'], $this->villesParDefaut($client), "L'adresse par défaut ne doit pas changer.");
        self::assertCount(2, $this->enBase($client));
    }

    public function testSaveEnregistreLesModifications(): void
    {
        $client = UserFactory::createOne();
        $adresse = $this->nouvelleAdresse($client, 'Bruxelles');
        $this->carnet->add($client, $adresse);
        $id = $adresse->getId();

        $adresse->setCity('Anvers');
        $this->carnet->save($adresse);
        $this->em->clear();

        self::assertSame('Anvers', $this->em->find(Address::class, $id)->getCity());
    }
}
