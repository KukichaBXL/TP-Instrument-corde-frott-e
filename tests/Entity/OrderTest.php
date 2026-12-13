<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Tests\Support\AdresseTestTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\UuidV7;

final class OrderTest extends TestCase
{
    use AdresseTestTrait;

    private function produit(string $nom, int $prixEnCentimes): Product
    {
        return (new Product())->setName($nom)->setPriceInCents($prixEnCentimes)->setStock(100);
    }

    public function testUneCommandeNeuveEstAuStatutPanierAvecUnTotalNulEtUnUuidV7(): void
    {
        $commande = new Order(new User(), self::adresse());

        self::assertSame(OrderStatus::Cart, $commande->getStatus(), 'Le statut initial doit être « cart ».');
        self::assertSame(0, $commande->getTotalInCents());
        self::assertCount(0, $commande->getItems());
        self::assertInstanceOf(UuidV7::class, $commande->getId());
        self::assertNull($commande->getUpdatedAt(), 'updatedAt doit être vide à la création.');
    }

    public function testLeTotalEstLaSommeDesLignesEnCentimes(): void
    {
        $commande = new Order(new User(), self::adresse());

        $commande->addItem($this->produit('A', 1999), 3)->addItem($this->produit('B', 1), 2)->addItem($this->produit('C', 100000), 1);

        // 3 x 1999 + 2 x 1 + 1 x 100000 = 105999
        self::assertSame(105999, $commande->getTotalInCents(), 'Le total doit être exact, sans arrondi.');
        self::assertCount(3, $commande->getItems());
    }

    public function testLeTotalEstUnEntierSansDerivePourDesPrixAvecCentimes(): void
    {
        $commande = new Order(new User(), self::adresse());

        // 3 x 3333 = 9999 : un calcul en flottant (33,33 x 3) donnerait 99,99 ± epsilon
        $commande->addItem($this->produit('A', 3333), 3);
        $commande->addItem($this->produit('B', 1999), 7);

        self::assertSame(9999 + 13993, $commande->getTotalInCents());
        self::assertIsInt($commande->getTotalInCents());
    }

    public function testLeTotalEstRecalculeApresChaqueAjout(): void
    {
        $commande = new Order(new User(), self::adresse());

        $commande->addItem($this->produit('A', 500), 2);
        self::assertSame(1000, $commande->getTotalInCents());

        $commande->addItem($this->produit('B', 250), 4);
        self::assertSame(2000, $commande->getTotalInCents());
    }

    public function testSetStatusMetAJourUpdatedAt(): void
    {
        $commande = new Order(new User(), self::adresse());

        $commande->setStatus(OrderStatus::PendingPayment);

        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        self::assertInstanceOf(\DateTimeImmutable::class, $commande->getUpdatedAt(), 'Un changement de statut doit horodater updatedAt.');
    }
}
