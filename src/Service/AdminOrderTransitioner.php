<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\Admin\RefundData;
use App\Dto\Admin\ShipmentData;
use App\Entity\Order;
use App\Mailer\OrderMailer;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Applique une transition de workflow demandée depuis le back-office.
 * Liste blanche stricte : `pay` (stock, email) n'est jamais accessible d'ici.
 *
 * Verrou sur la commande ici ; les produits sont verrouillés ensuite par `StockManager::restockOrder()` (ordre commande puis produits triés : pas d'interblocage).
 */
final class AdminOrderTransitioner
{
    public const TRANSITIONS = ['ship', 'cancel', 'refund'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Target('order_process')] private readonly WorkflowInterface $orderProcess,
        private readonly OrderMailer $orderMailer,
    ) {
    }

    /**
     * @return bool true si la commande a été expédiée, false si la transition n'est plus possible
     */
    public function ship(Order $order, ShipmentData $shipment): bool
    {
        return $this->transition($order, 'ship', ['shipment' => $shipment]);
    }

    /**
     * @return bool true si la commande a été annulée, false si la transition n'est plus possible
     */
    public function cancel(Order $order): bool
    {
        return $this->transition($order, 'cancel');
    }

    /**
     * @return bool true si la commande a été remboursée, false si la transition n'est plus possible
     */
    public function refund(Order $order, RefundData $refund): bool
    {
        return $this->transition($order, 'refund', ['refund' => $refund]);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function transition(Order $order, string $transition, array $context = []): bool
    {
        if (!\in_array($transition, self::TRANSITIONS, true)) {
            throw new \InvalidArgumentException(\sprintf('Transition « %s » non autorisée depuis l\'administration.', $transition));
        }

        try {
            $applied = $this->entityManager->wrapInTransaction(function () use ($order, $transition, $context): bool {
                // Verrou SELECT ... FOR UPDATE et relecture du statut en base (anti-concurrence avec un paiement).
                $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);

                if (!$this->orderProcess->can($order, $transition)) {
                    return false;
                }

                $this->orderProcess->apply($order, $transition, $context);

                return true;
            });
        } catch (\Throwable $exception) {
            $this->orderMailer->discardScheduled();

            throw $exception;
        }

        // Après le commit seulement : un échec ne doit jamais notifier le client.
        if ($applied) {
            $this->orderMailer->sendScheduled();
        } else {
            $this->orderMailer->discardScheduled();
        }

        return $applied;
    }
}
