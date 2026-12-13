<?php

declare(strict_types=1);

namespace App\Tests\Service\Admin;

use App\Enum\InstrumentCategory;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\Admin\DashboardStats;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class DashboardStatsTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function stats(): DashboardStats
    {
        return self::getContainer()->get(DashboardStats::class);
    }

    private function commande(OrderStatus $statut, int $prixEnCentimes): void
    {
        $produit = ProductFactory::createOne(['priceInCents' => $prixEnCentimes, 'stock' => 5, 'category' => InstrumentCategory::Violin]);
        OrderFactory::new(['customer' => UserFactory::createOne()])
            ->withLignes([[$produit, 1]])
            ->withStatut($statut)
            ->create();
    }

    public function testBaseVideDonneDesZeros(): void
    {
        self::bootKernel();

        self::assertSame(0, $this->stats()->ordersToShip());
        self::assertSame(0, $this->stats()->ordersPendingPayment());
        self::assertSame(0, $this->stats()->revenueInCents());
        self::assertSame(0, $this->stats()->productsOutOfStock());
        self::assertSame([], $this->stats()->latestOrders());
    }

    public function testIndicateursSurUnJeuDeDonnees(): void
    {
        self::bootKernel();
        $this->commande(OrderStatus::Paid, 10000);
        $this->commande(OrderStatus::Paid, 2550);
        $this->commande(OrderStatus::Shipped, 5001);
        $this->commande(OrderStatus::PendingPayment, 70000);
        $this->commande(OrderStatus::Cancelled, 90000);
        $this->commande(OrderStatus::Refunded, 80000);
        ProductFactory::createOne(['stock' => 0]);

        $stats = $this->stats();

        self::assertSame(2, $stats->ordersToShip());
        self::assertSame(1, $stats->ordersPendingPayment());
        // Payées + expédiées seulement, en centimes entiers.
        self::assertSame(10000 + 2550 + 5001, $stats->revenueInCents());
        self::assertSame(1, $stats->productsOutOfStock());
        self::assertCount(DashboardStats::LATEST_ORDERS, $stats->latestOrders());
    }

    public function testStockFaibleSeBaseSurLeSeuilDeChaqueProduit(): void
    {
        self::bootKernel();
        ProductFactory::createOne(['name' => 'Violon unique', 'category' => InstrumentCategory::Violin, 'stock' => 1, 'lowStockThreshold' => null]);
        ProductFactory::createOne(['name' => 'Sourdine rare', 'category' => InstrumentCategory::Accessory, 'stock' => 2, 'lowStockThreshold' => 3]);
        ProductFactory::createOne(['name' => 'Colophane épuisée', 'category' => InstrumentCategory::Accessory, 'stock' => 0, 'lowStockThreshold' => 3]);
        ProductFactory::createOne(['name' => 'Cordes abondantes', 'category' => InstrumentCategory::Accessory, 'stock' => 20, 'lowStockThreshold' => 3]);

        $noms = array_map(static fn ($p): string => $p->getName(), $this->stats()->lowStockProducts());

        self::assertSame(['Colophane épuisée', 'Sourdine rare'], $noms);
    }
}
