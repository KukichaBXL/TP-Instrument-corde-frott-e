<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Order>
 */
final class OrderFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Order::class;
    }

    /**
     * Ajoute des lignes via Order::addItem() (snapshot + recalcul du total).
     * Un produit ne doit apparaître qu'une fois (unicité commande / produit).
     *
     * @param list<array{Product, int}> $lignes paires [produit, quantité]
     */
    public function withLignes(array $lignes): static
    {
        return $this->afterInstantiate(static function (Order $order) use ($lignes): void {
            foreach ($lignes as [$produit, $quantite]) {
                $order->addItem($produit, $quantite);
            }
        });
    }

    /**
     * Force un statut pour les données de démo uniquement.
     *
     * Le workflow `order_process` n'est pas encore configuré (étape 7) : on utilise donc
     * Order::setStatus() (@internal) directement. À remplacer par WorkflowInterface::apply()
     * une fois le workflow en place.
     */
    public function withStatut(OrderStatus $statut): static
    {
        return $this->afterInstantiate(static function (Order $order) use ($statut): void {
            if (OrderStatus::Cart !== $statut) {
                $order->setStatus($statut);
            }
        });
    }

    protected function defaults(): array
    {
        return [
            'customer' => UserFactory::new(),
        ];
    }
}
