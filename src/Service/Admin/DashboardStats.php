<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;

/**
 * Indicateurs du tableau de bord d'administration (agrégats SQL, montants en centimes entiers).
 */
final readonly class DashboardStats
{
    /** Stock en deçà duquel un accessoire est signalé comme faible (inclus). */
    public const LOW_STOCK_THRESHOLD = 3;

    public const LATEST_ORDERS = 5;
    public const LOW_STOCK_LIMIT = 8;

    public function __construct(
        private OrderRepository $orders,
        private ProductRepository $products,
    ) {
    }

    /** Commandes payées, en attente d'expédition. */
    public function ordersToShip(): int
    {
        return $this->orders->countByStatus(OrderStatus::Paid);
    }

    public function ordersPendingPayment(): int
    {
        return $this->orders->countByStatus(OrderStatus::PendingPayment);
    }

    /** Chiffre d'affaires encaissé (commandes payées et expédiées), en centimes. */
    public function revenueInCents(): int
    {
        return $this->orders->sumTotalInCentsByStatuses([OrderStatus::Paid, OrderStatus::Shipped]);
    }

    public function productsOutOfStock(): int
    {
        return $this->products->countOutOfStock();
    }

    /** @return list<Order> */
    public function latestOrders(): array
    {
        return $this->orders->findLatest(self::LATEST_ORDERS);
    }

    /** @return list<Product> */
    public function lowStockProducts(): array
    {
        return $this->products->findAccessoriesLowStock(self::LOW_STOCK_THRESHOLD, self::LOW_STOCK_LIMIT);
    }
}
