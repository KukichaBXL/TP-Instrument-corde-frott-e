<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Address;
use App\Entity\Order;
use App\Entity\User;
use App\Factory\AddressFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\ValueObject\PostalAddress;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * L'adresse de livraison d'une commande est un instantané : le carnet n'a aucune influence sur elle.
 */
final class OrderAdresseTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function commandeLivreeA(Address $adresse, User $client): Order
    {
        $produit = ProductFactory::createOne(['stock' => 5, 'imageFilename' => 'violon.jpg']);

        return OrderFactory::new(['customer' => $client])->livreeA($adresse)->withLignes([[$produit, 1]])->create();
    }

    public function testLeConstructeurCopieToutesLesDonneesDeLAdresse(): void
    {
        $adresse = new PostalAddress('Camille', 'Dupont', 'Quatuor', '8, rue Haute', 'Bât. B', '1000', 'Bruxelles', 'BE', '+32 2 123 45 67');

        $commande = new Order(new User(), $adresse);

        self::assertEquals($adresse, $commande->getShippingAddress());
    }

    public function testLeSnapshotResteFigeApresModificationDeLAdresseDuCarnet(): void
    {
        $client = UserFactory::createOne();
        $adresse = AddressFactory::createOne(['owner' => $client, 'line1' => '8, rue Haute', 'city' => 'Bruxelles', 'countryCode' => 'BE', 'company' => 'Quatuor']);
        $commande = $this->commandeLivreeA($adresse, $client);
        $idCommande = $commande->getId();

        $adresse->setLine1('1, avenue Nouvelle')->setCity('Genève')->setCountryCode('CH')->setCompany(null);
        $this->em()->flush();
        $this->em()->clear();

        $snapshot = $this->em()->find(Order::class, $idCommande)->getShippingAddress();
        self::assertSame('8, rue Haute', $snapshot->line1, 'La rue doit rester celle de la commande.');
        self::assertSame('Bruxelles', $snapshot->city);
        self::assertSame('BE', $snapshot->countryCode);
        self::assertSame('Quatuor', $snapshot->company);
    }

    public function testLeSnapshotSurvitALaSuppressionDeLAdresseDuCarnet(): void
    {
        $client = UserFactory::createOne();
        $adresse = AddressFactory::createOne(['owner' => $client, 'city' => 'Bruxelles']);
        $commande = $this->commandeLivreeA($adresse, $client);
        $idCommande = $commande->getId();

        $this->em()->remove($adresse);
        $this->em()->flush();
        $this->em()->clear();

        $snapshot = $this->em()->find(Order::class, $idCommande)->getShippingAddress();
        self::assertNotNull($snapshot, 'La commande doit conserver son adresse après suppression de celle du carnet.');
        self::assertSame('Bruxelles', $snapshot->city);
    }

    public function testUneAncienneCommandeSansAdresseRenvoieNull(): void
    {
        $client = UserFactory::createOne();
        $commande = $this->commandeLivreeA(AddressFactory::createOne(['owner' => $client]), $client);
        $idCommande = $commande->getId();
        $colonnes = ['first_name', 'last_name', 'company', 'line1', 'line2', 'postal_code', 'city', 'country_code', 'phone'];
        $affectations = implode(', ', array_map(static fn (string $c): string => 'shipping_'.$c.' = NULL', $colonnes));
        $this->em()->getConnection()->executeStatement('UPDATE `order` SET '.$affectations.' WHERE id = ?', [$idCommande->toBinary()]);
        $this->em()->clear();

        self::assertNull($this->em()->find(Order::class, $idCommande)->getShippingAddress(), 'Une commande antérieure à l\'ADR 0007 n\'a pas d\'adresse.');
    }

    public function testLesColonnesDeLAdresseSontNullablesEnBase(): void
    {
        /** @var Connection $connexion */
        $connexion = $this->em()->getConnection();
        $colonnes = $connexion->createSchemaManager()->introspectTable('order')->getColumns();

        foreach ($colonnes as $colonne) {
            if (str_starts_with($colonne->getName(), 'shipping_')) {
                self::assertFalse($colonne->getNotnull(), $colonne->getName().' doit être nullable (commandes anciennes).');
            }
        }
    }
}
