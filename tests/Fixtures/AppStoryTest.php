<?php

declare(strict_types=1);

namespace App\Tests\Fixtures;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Story\AppStory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AppStoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLaStoryProduitLesSixStatuts(): void
    {
        AppStory::load();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $statuts = array_map(static fn (Order $o): string => $o->getStatus()->value, $em->getRepository(Order::class)->findAll());

        self::assertEqualsCanonicalizing(
            array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases()),
            array_values(array_unique($statuts)),
            'Les données de démo doivent couvrir les six statuts.',
        );
    }

    public function testLeChargementDecrementeLeStockDesCommandesPayeesSansEnvoyerDEmail(): void
    {
        AppStory::load();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $catalogue = ProductFactory::catalogue();
        $stock = static fn (int $i): int => $em->getRepository(Product::class)->findOneBy(['name' => $catalogue[$i]['name']])->getStock();

        // Commandes payées, expédiée et remboursée : stock initial diminué des quantités.
        self::assertSame(1, $stock(5), 'Commande payée : 2 - 1.');
        self::assertSame(2, $stock(9), 'Commande payée : 3 - 1.');
        self::assertSame(1, $stock(3), 'Commande expédiée : 2 - 1.');
        self::assertSame(27, $stock(12), 'Commande expédiée : 30 - 3.');
        self::assertSame(18, $stock(13), 'Commande remboursée : 20 - 2.');
        self::assertSame(11, $stock(14), 'Commande remboursée : 12 - 1.');

        // Paniers, commande en attente et annulée : stock intact.
        self::assertSame(2, $stock(0), 'Panier : stock inchangé.');
        self::assertSame(5, $stock(11), 'Panier : stock inchangé.');
        self::assertSame(3, $stock(1), 'En attente : stock inchangé.');
        self::assertSame(1, $stock(7), 'Annulée : stock inchangé.');

        self::assertEmailCount(0);
    }

    public function testLaSelectionDExceptionCompteAuMoinsTroisPiecesEnStock(): void
    {
        AppStory::load();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $selection = $em->getRepository(Product::class)->findFeatured(10);

        self::assertGreaterThanOrEqual(3, \count($selection), 'La sélection de démo doit contenir au moins 3 pièces en stock.');
    }

    public function testChaqueImageDuCatalogueExisteEtEstUnique(): void
    {
        $racine = self::getContainer()->getParameter('kernel.project_dir');
        $images = array_column(ProductFactory::catalogue(), 'image');

        foreach ($images as $image) {
            self::assertFileExists($racine.'/fixtures/images/'.$image, 'Image absente : '.$image);
        }
        self::assertCount(\count($images), array_unique($images), 'Chaque produit doit avoir sa propre photo.');
        self::assertCount(15, $images);
    }

    public function testLeCatalogueNeCiteAucuneMarqueReelle(): void
    {
        $texte = json_encode(ProductFactory::catalogue(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);

        foreach (['Yamaha', 'Eastman', 'Stentor', 'Pirastro', 'Dominant', 'Gewa', 'Stradivari', 'Guarneri', 'Larsen', 'Cremona '] as $marque) {
            self::assertStringNotContainsStringIgnoringCase($marque, $texte, 'Marque ou nom réel interdit dans le catalogue fictif : '.$marque);
        }
    }

    public function testChaqueProduitDeDemoPorteSesChampsEditoriaux(): void
    {
        AppStory::load();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $catalogue = ProductFactory::catalogue();
        $belcastri = $em->getRepository(Product::class)->findOneBy(['name' => $catalogue[2]['name']]);

        self::assertSame('Ottavio Belcastri', $belcastri->getMaker());
        self::assertSame(1926, $belcastri->getYearMade());
        self::assertTrue($belcastri->hasCertificate());
        self::assertTrue($belcastri->isFeatured());
        self::assertSame('met-503045-violon.jpg', $belcastri->getImageFilename());
        self::assertCount(5, $belcastri->getIncludedServicesList());
    }
}
