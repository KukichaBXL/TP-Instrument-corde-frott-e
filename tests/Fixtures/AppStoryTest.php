<?php

declare(strict_types=1);

namespace App\Tests\Fixtures;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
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
        $stock = static fn (string $nom): int => $em->getRepository(Product::class)->findOneBy(['name' => $nom])->getStock();

        // Commandes payées, expédiée et remboursée : stock initial diminué des quantités.
        self::assertSame(3, $stock('Violoncelle 4/4 Eastman VC100'), 'Commande payée : 4 - 1.');
        self::assertSame(9, $stock('Archet violoncelle en fibre de carbone'), 'Commande payée : 10 - 1.');
        self::assertSame(4, $stock('Alto 40 cm Yamaha Série Standard'), 'Commande expédiée : 5 - 1.');
        self::assertSame(57, $stock('Colophane Pirastro Gold'), 'Commande expédiée : 60 - 3.');
        self::assertSame(23, $stock('Mentonnière et coussin d\'épaule'), 'Commande remboursée : 25 - 2.');
        self::assertSame(79, $stock('Sourdine pratique en caoutchouc'), 'Commande remboursée : 80 - 1.');

        // Paniers, commande en attente et annulée : stock intact.
        self::assertSame(12, $stock('Violon d\'étude 4/4 Cremona'), 'Panier : stock inchangé.');
        self::assertSame(40, $stock('Jeu de cordes Dominant pour violon'), 'Panier : stock inchangé.');
        self::assertSame(8, $stock('Violon Stentor Student II 3/4'), 'En attente : stock inchangé.');
        self::assertSame(2, $stock('Contrebasse 3/4 Gewa Pure'), 'Annulée : stock inchangé.');

        self::assertEmailCount(0);
    }
}
