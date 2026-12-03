<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Product;
use PHPUnit\Framework\TestCase;

final class ProductTest extends TestCase
{
    private function produit(int $stock): Product
    {
        return (new Product())->setStock($stock);
    }

    public function testDecreaseStockRetireLaQuantite(): void
    {
        $produit = $this->produit(5);

        $produit->decreaseStock(2);

        self::assertSame(3, $produit->getStock(), 'Le stock doit diminuer de la quantité retirée.');
    }

    public function testDecreaseStockPeutViderLeStock(): void
    {
        $produit = $this->produit(5);

        $produit->decreaseStock(5);

        self::assertSame(0, $produit->getStock(), 'Retirer tout le stock est autorisé.');
    }

    public function testDecreaseStockRefuseUneQuantiteNulle(): void
    {
        $produit = $this->produit(5);

        try {
            $produit->decreaseStock(0);
            self::fail('Une quantité nulle doit lever une InvalidArgumentException.');
        } catch (\InvalidArgumentException) {
            self::assertSame(5, $produit->getStock(), 'Le stock ne doit pas changer.');
        }
    }

    public function testDecreaseStockRefuseUneQuantiteNegative(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->produit(5)->decreaseStock(-1);
    }

    public function testDecreaseStockRefuseUneQuantiteSuperieureAuStock(): void
    {
        $produit = $this->produit(2);

        try {
            $produit->decreaseStock(3);
            self::fail('Une quantité supérieure au stock doit lever une DomainException.');
        } catch (\DomainException) {
            self::assertSame(2, $produit->getStock(), 'Le stock ne doit pas changer après un refus.');
        }
    }
}
