<?php

declare(strict_types=1);

namespace App\Tests\Fixtures;

use App\Entity\Order;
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
}
