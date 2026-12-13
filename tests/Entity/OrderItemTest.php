<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use App\Tests\Support\AdresseTestTrait;
use PHPUnit\Framework\TestCase;

final class OrderItemTest extends TestCase
{
    use AdresseTestTrait;

    private function produit(): Product
    {
        return (new Product())->setName('Violon A')->setPriceInCents(29900)->setStock(10)->setImageFilename('violon.jpg');
    }

    public function testLaLigneCopieNomImageEtPrixDuProduit(): void
    {
        $produit = $this->produit();
        $commande = new Order(new User(), self::adresse());

        $commande->addItem($produit, 2);
        $ligne = $commande->getItems()->first();

        self::assertSame('Violon A', $ligne->getProductName());
        self::assertSame('violon.jpg', $ligne->getProductImage());
        self::assertSame(29900, $ligne->getUnitPriceInCents());
        self::assertSame(2, $ligne->getQuantity());
        self::assertSame(59800, $ligne->getLineTotalInCents(), 'Total de ligne = prix unitaire x quantité, en centimes.');
        self::assertSame($produit, $ligne->getProduct());
        self::assertSame($commande, $ligne->getOrder());
    }

    public function testLeSnapshotResteFigeQuandLeProduitChangeEnMemoire(): void
    {
        $produit = $this->produit();
        $commande = new Order(new User(), self::adresse());
        $commande->addItem($produit, 2);
        $ligne = $commande->getItems()->first();

        $produit->setName('Nouveau nom')->setPriceInCents(99999)->setImageFilename('autre.jpg')->setStock(0);

        self::assertSame('Violon A', $ligne->getProductName(), 'Le nom doit rester figé.');
        self::assertSame('violon.jpg', $ligne->getProductImage(), 'L\'image doit rester figée.');
        self::assertSame(29900, $ligne->getUnitPriceInCents(), 'Le prix unitaire doit rester figé.');
        self::assertSame(59800, $ligne->getLineTotalInCents());
        self::assertSame(59800, $commande->getTotalInCents(), 'Le total de la commande ne doit pas suivre le nouveau prix.');
    }

    public function testLaLigneNAPasDeSetterNiDeConstructeurPublic(): void
    {
        $classe = new \ReflectionClass(OrderItem::class);

        self::assertFalse($classe->getConstructor()?->isPublic(), 'Le constructeur doit être privé.');
        foreach ($classe->getMethods(\ReflectionMethod::IS_PUBLIC) as $methode) {
            self::assertStringStartsNotWith('set', $methode->getName(), 'OrderItem est une archive immuable : aucun setter.');
        }
    }
}
