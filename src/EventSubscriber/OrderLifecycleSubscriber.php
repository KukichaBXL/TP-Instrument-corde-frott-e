<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Dto\Admin\RefundData;
use App\Dto\Admin\ShipmentData;
use App\Entity\Order;
use App\Enum\OrderEmail;
use App\Mailer\OrderMailer;
use App\Service\Stock\StockManager;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Component\Workflow\Event\TransitionEvent;

/**
 * Effets de bord des transitions `ship`, `cancel` et `refund` : enregistrement des données portées par le contexte,
 * remise en stock éventuelle et programmation des emails (envoyés après le commit par l'appelant).
 *
 * Le contexte `fixtures` supprime les emails (les données de démo ne sont pas notifiées).
 */
final class OrderLifecycleSubscriber
{
    public function __construct(
        private readonly OrderMailer $orderMailer,
        private readonly StockManager $stockManager,
    ) {
    }

    /**
     * Toute expédition porte ses données (transporteur, suivi) : sans elles, la transition est refusée.
     */
    #[AsEventListener(event: 'workflow.order_process.transition.ship')]
    public function onShip(TransitionEvent $event): void
    {
        /** @var Order $order */
        $order = $event->getSubject();
        $shipment = $event->getContext()['shipment'] ?? null;

        if (!$shipment instanceof ShipmentData || null === $shipment->carrier) {
            throw new \LogicException('Une expédition exige des données d\'expédition (transporteur, numéro de suivi).');
        }

        $order->recordShipment($shipment->carrier, $shipment->trackingNumber);
    }

    /**
     * Le motif est facultatif : absent du contexte, il reste nul.
     */
    #[AsEventListener(event: 'workflow.order_process.transition.refund')]
    public function onRefund(TransitionEvent $event): void
    {
        /** @var Order $order */
        $order = $event->getSubject();
        $refund = $event->getContext()['refund'] ?? null;

        $order->recordRefundReason($refund instanceof RefundData ? $refund->reason : null);
    }

    /**
     * Remise en stock des articles, par défaut (contexte sans données de remboursement).
     */
    #[AsEventListener(event: 'workflow.order_process.completed.refund')]
    public function onRefundCompleted(CompletedEvent $event): void
    {
        /** @var Order $order */
        $order = $event->getSubject();
        $refund = $event->getContext()['refund'] ?? null;

        if (!$refund instanceof RefundData || $refund->restock) {
            $this->stockManager->restockOrder($order);
        }

        $this->schedule($event, OrderEmail::Refunded);
    }

    #[AsEventListener(event: 'workflow.order_process.completed.ship')]
    public function onShipCompleted(CompletedEvent $event): void
    {
        $this->schedule($event, OrderEmail::Shipped);
    }

    #[AsEventListener(event: 'workflow.order_process.completed.cancel')]
    public function onCancelCompleted(CompletedEvent $event): void
    {
        $this->schedule($event, OrderEmail::Cancelled);
    }

    private function schedule(CompletedEvent $event, OrderEmail $type): void
    {
        if (true === ($event->getContext()['fixtures'] ?? false)) {
            return;
        }

        /** @var Order $order */
        $order = $event->getSubject();
        $this->orderMailer->schedule($order, $type);
    }
}
