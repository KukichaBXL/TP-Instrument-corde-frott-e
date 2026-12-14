<?php

declare(strict_types=1);

namespace App\Factory;

use App\Dto\Admin\RefundData;
use App\Dto\Admin\ShipmentData;
use App\Entity\Address;
use App\Entity\Order;
use App\Entity\Product;
use App\Enum\Carrier;
use App\Enum\OrderStatus;
use App\ValueObject\PostalAddress;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Order>
 */
final class OrderFactory extends PersistentObjectFactory
{
    public function __construct(
        #[Target('order_process')] private readonly WorkflowInterface $orderProcess,
    ) {
        parent::__construct();
    }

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
     * Donne un statut aux données de démo en appliquant les transitions du workflow
     * (jamais Order::setStatus()). À appeler après withLignes().
     */
    public function withStatut(OrderStatus $statut): static
    {
        return $this->afterInstantiate(function (Order $order) use ($statut): void {
            foreach (self::transitionsPour($statut) as $transition) {
                // Le contexte « fixtures » ignore l'email ; `ship` exige ses données d'expédition, `refund` remet en stock.
                $this->orderProcess->apply($order, $transition, [
                    'fixtures' => true,
                    'shipment' => new ShipmentData(Carrier::Colissimo, 'DEMO'.strtoupper(substr(str_replace('-', '', $order->getId()->toRfc4122()), -10))),
                    'refund' => new RefundData('Remboursement de démonstration', true),
                ]);
            }
        });
    }

    /**
     * Chemin de transitions du workflow `order_process` menant à chaque statut.
     *
     * @return list<string>
     */
    private static function transitionsPour(OrderStatus $statut): array
    {
        return match ($statut) {
            OrderStatus::Cart => [],
            OrderStatus::PendingPayment => ['checkout'],
            OrderStatus::Paid => ['checkout', 'pay'],
            OrderStatus::Shipped => ['checkout', 'pay', 'ship'],
            OrderStatus::Cancelled => ['checkout', 'cancel'],
            OrderStatus::Refunded => ['checkout', 'pay', 'refund'],
        };
    }

    /**
     * Livre à l'adresse du carnet donnée (copiée en snapshot dans la commande).
     */
    public function livreeA(Address $adresse): static
    {
        return $this->with(['shippingAddress' => $adresse->toPostalAddress()]);
    }

    protected function defaults(): array
    {
        return [
            'customer' => UserFactory::new(),
            'shippingAddress' => new PostalAddress(
                self::faker()->firstName(),
                self::faker()->lastName(),
                null,
                self::faker()->streetAddress(),
                null,
                (string) self::faker()->numberBetween(1000, 9999),
                self::faker()->city(),
                'BE',
                null,
            ),
        ];
    }
}
