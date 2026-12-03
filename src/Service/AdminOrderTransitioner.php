<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Applique une transition de workflow demandée depuis le back-office.
 * Liste blanche stricte : `pay` (stock, email) n'est jamais accessible d'ici.
 */
final class AdminOrderTransitioner
{
    public const TRANSITIONS = ['ship', 'cancel', 'refund'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Target('order_process')] private readonly WorkflowInterface $orderProcess,
    ) {
    }

    /**
     * @return bool true si la transition a été appliquée, false si elle n'est plus possible
     *
     * @throws \InvalidArgumentException si la transition n'est pas autorisée depuis l'administration
     */
    public function apply(Order $order, string $transition): bool
    {
        if (!\in_array($transition, self::TRANSITIONS, true)) {
            throw new \InvalidArgumentException(\sprintf('Transition « %s » non autorisée depuis l\'administration.', $transition));
        }

        return $this->entityManager->wrapInTransaction(function () use ($order, $transition): bool {
            // Verrou SELECT ... FOR UPDATE et relecture du statut en base (anti-concurrence avec un paiement).
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);

            if (!$this->orderProcess->can($order, $transition)) {
                return false;
            }

            $this->orderProcess->apply($order, $transition);

            return true;
        });
    }
}
