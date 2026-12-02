<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Order;
use App\Entity\OrderItem;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Crée une ligne de commande via Order::addItem() (OrderItem n'a ni setter ni constructeur public).
 *
 * @extends PersistentObjectFactory<OrderItem>
 */
final class OrderItemFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return OrderItem::class;
    }

    protected function defaults(): array
    {
        return [
            'order' => OrderFactory::new(),
            'product' => ProductFactory::new(),
            'quantity' => self::faker()->numberBetween(1, 3),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): OrderItem {
            /** @var Order $order */
            $order = $attributes['order'];
            $order->addItem($attributes['product'], $attributes['quantity']);

            return $order->getItems()->last();
        });
    }
}
