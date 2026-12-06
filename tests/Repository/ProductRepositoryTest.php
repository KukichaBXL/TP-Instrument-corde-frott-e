<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ProductRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function repository(): ProductRepository
    {
        return self::getContainer()->get(ProductRepository::class);
    }

    /**
     * @param list<\App\Entity\Product> $produits
     *
     * @return list<string>
     */
    private static function noms(array $produits): array
    {
        return array_map(static fn ($p): string => $p->getName(), $produits);
    }

    public function testFindFeaturedNeRenvoieQueLesPiecesMisesEnAvantEtEnStock(): void
    {
        ProductFactory::createOne(['name' => 'Choisie', 'featured' => true, 'stock' => 2, 'imageFilename' => 'violon.jpg']);
        ProductFactory::createOne(['name' => 'Choisie mais épuisée', 'featured' => true, 'stock' => 0, 'imageFilename' => 'violon.jpg']);
        ProductFactory::createOne(['name' => 'Ordinaire', 'featured' => false, 'stock' => 9, 'imageFilename' => 'violon.jpg']);

        $resultat = $this->repository()->findFeatured();

        self::assertSame(['Choisie'], self::noms($resultat), 'Seules les pièces mises en avant et en stock sont attendues.');
    }

    public function testFindFeaturedRespecteLaLimite(): void
    {
        for ($i = 1; $i <= 6; ++$i) {
            ProductFactory::createOne(['name' => 'Pièce '.$i, 'featured' => true, 'stock' => 1, 'imageFilename' => 'violon.jpg']);
        }

        self::assertCount(4, $this->repository()->findFeatured(), 'La limite par défaut est de 4.');
        self::assertCount(2, $this->repository()->findFeatured(2));
        self::assertCount(6, $this->repository()->findFeatured(10));
    }

    public function testFindFeaturedTrieLesPlusRecentesDAbord(): void
    {
        $ancien = ProductFactory::createOne(['name' => 'Ancienne', 'featured' => true, 'stock' => 1, 'imageFilename' => 'violon.jpg']);
        $recent = ProductFactory::createOne(['name' => 'Récente', 'featured' => true, 'stock' => 1, 'imageFilename' => 'violon.jpg']);

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement(
            'UPDATE product SET created_at = :date WHERE id = :id',
            ['date' => '2020-01-01 10:00:00', 'id' => $ancien->getId()->toBinary()],
        );
        $em->clear();

        self::assertSame(['Récente', 'Ancienne'], self::noms($this->repository()->findFeatured()), 'La plus récente doit venir en premier.');
        self::assertNotNull($recent->getId());
    }

    public function testFindFeaturedEstVideSansSelection(): void
    {
        ProductFactory::createOne(['featured' => false, 'stock' => 3, 'imageFilename' => 'violon.jpg']);

        self::assertSame([], $this->repository()->findFeatured());
    }
}
