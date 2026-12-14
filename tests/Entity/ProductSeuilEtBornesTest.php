<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Product;
use App\Enum\InstrumentCategory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ProductSeuilEtBornesTest extends KernelTestCase
{
    private function produit(): Product
    {
        return (new Product())->setName('Violon')->setCategory(InstrumentCategory::Violin)->setPriceInCents(1000)->setStock(1);
    }

    /** @return list<string> */
    private function chemins(Product $produit): array
    {
        self::bootKernel();

        return array_map(static fn ($v): string => $v->getPropertyPath(), iterator_to_array(self::getContainer()->get(ValidatorInterface::class)->validate($produit)));
    }

    public function testSansSeuilAucuneAlerteMemeEnRupture(): void
    {
        $produit = $this->produit()->setStock(0)->setLowStockThreshold(null);

        self::assertFalse($produit->isLowStock(), 'Seuil null = aucune alerte.');
    }

    public function testLAlerteSeDeclencheQuandLeStockAtteintLeSeuil(): void
    {
        $produit = $this->produit()->setLowStockThreshold(3);

        self::assertTrue($produit->setStock(3)->isLowStock(), 'Le seuil est inclus.');
        self::assertTrue($produit->setStock(0)->isLowStock());
        self::assertFalse($produit->setStock(4)->isLowStock());
    }

    public function testUnSeuilAZeroNAlerteQueEnRupture(): void
    {
        $produit = $this->produit()->setLowStockThreshold(0);

        self::assertFalse($produit->setStock(1)->isLowStock());
        self::assertTrue($produit->setStock(0)->isLowStock());
    }

    /**
     * @return iterable<string, array{string, int, bool}>
     */
    public static function bornes(): iterable
    {
        yield 'stock 100000 accepté' => ['stock', 100000, false];
        yield 'stock 100001 refusé' => ['stock', 100001, true];
        yield 'stock négatif refusé' => ['stock', -1, true];
        yield 'prix 100000000 accepté' => ['priceInCents', 100000000, false];
        yield 'prix 100000001 refusé' => ['priceInCents', 100000001, true];
        yield 'seuil 1000 accepté' => ['lowStockThreshold', 1000, false];
        yield 'seuil 1001 refusé' => ['lowStockThreshold', 1001, true];
        yield 'seuil négatif refusé' => ['lowStockThreshold', -1, true];
    }

    #[DataProvider('bornes')]
    public function testLesBornesDeValidation(string $propriete, int $valeur, bool $refuse): void
    {
        $produit = $this->produit();
        match ($propriete) {
            'stock' => $produit->setStock($valeur),
            'priceInCents' => $produit->setPriceInCents($valeur),
            'lowStockThreshold' => $produit->setLowStockThreshold($valeur),
            default => throw new \LogicException('Propriété inconnue : '.$propriete),
        };

        $chemins = $this->chemins($produit);

        self::assertSame($refuse, \in_array($propriete, $chemins, true), 'Violation attendue : '.($refuse ? 'oui' : 'non').' pour '.$propriete.' = '.$valeur);
    }

    public function testLesMutateursDeStockRefusentLesQuantitesInvalides(): void
    {
        $produit = $this->produit()->setStock(2);

        try {
            $produit->decreaseStock(3);
            self::fail('Retirer plus que le stock doit lever une exception.');
        } catch (\DomainException) {
            self::assertSame(2, $produit->getStock(), 'Le stock ne doit pas bouger après le refus.');
        }

        $this->expectException(\InvalidArgumentException::class);
        $produit->increaseStock(0);
    }
}
