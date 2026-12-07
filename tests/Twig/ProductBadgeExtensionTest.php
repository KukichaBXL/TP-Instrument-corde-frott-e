<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Entity\Product;
use App\Enum\InstrumentCategory;
use App\Twig\ProductBadgeExtension;
use PHPUnit\Framework\TestCase;

final class ProductBadgeExtensionTest extends TestCase
{
    private function produit(int $stock, InstrumentCategory $categorie = InstrumentCategory::Violin, bool $certificat = false, bool $selection = false): Product
    {
        return (new Product())
            ->setName('Test')
            ->setCategory($categorie)
            ->setStock($stock)
            ->setHasCertificate($certificat)
            ->setFeatured($selection);
    }

    /** @return list<string> */
    private function libelles(Product $produit): array
    {
        return array_column((new ProductBadgeExtension())->badges($produit), 'label');
    }

    public function testUnProduitEpuiseEstVendu(): void
    {
        self::assertSame(['Vendu'], $this->libelles($this->produit(0)));
    }

    public function testUnExemplaireUniqueEstUnePieceUnique(): void
    {
        self::assertSame(['Pièce unique'], $this->libelles($this->produit(1)));
    }

    public function testUnAccessoireEnUnExemplaireNEstPasUnePieceUnique(): void
    {
        self::assertSame([], $this->libelles($this->produit(1, InstrumentCategory::Accessory)));
    }

    public function testAuPlusDeuxBadgesParOrdreDePriorite(): void
    {
        $badges = $this->libelles($this->produit(1, InstrumentCategory::Cello, true, true));

        self::assertSame(['Pièce unique', 'Certificat'], $badges);
    }

    public function testUnProduitEnStockSansParticulariteNAPasDeBadge(): void
    {
        self::assertSame([], $this->libelles($this->produit(5)));
    }
}
