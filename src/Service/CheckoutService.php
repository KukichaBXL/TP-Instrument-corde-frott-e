<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Entity\User;
use App\Exception\CheckoutException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Transforme le panier de session en commande (snapshot des lignes) dans une transaction.
 */
final class CheckoutService
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly EntityManagerInterface $entityManager,
        #[Target('order_process')] private readonly WorkflowInterface $orderProcess,
    ) {
    }

    /**
     * @throws CheckoutException panier vide ou ajusté (rien n'est écrit)
     */
    public function placeOrder(User $customer): Order
    {
        $cart = $this->cartService->getCart();

        // Contrôles avant la transaction : wrapInTransaction() ferme l'EntityManager sur exception.
        if ($cart->isEmpty()) {
            throw CheckoutException::emptyCart();
        }
        if ($cart->adjusted) {
            throw CheckoutException::cartAdjusted();
        }

        $order = $this->entityManager->wrapInTransaction(function () use ($cart, $customer): Order {
            $order = new Order($customer);
            foreach ($cart->lines as $line) {
                $order->addItem($line->product, $line->quantity);
            }
            $this->orderProcess->apply($order, 'checkout');
            $this->entityManager->persist($order);

            return $order;
        });

        // Après le commit seulement : un échec de la transaction laisse le panier intact.
        $this->cartService->clear();

        return $order;
    }
}
