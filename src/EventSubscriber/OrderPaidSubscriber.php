<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Mailer\OrderConfirmationMailer;
use App\Service\Stock\StockManager;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Après la transition « pay » : décrémente les stocks (via StockManager, qui journalise la vente) et programme l'email de confirmation
 * (envoyé après le commit par PaymentResultHandler).
 */
final class OrderPaidSubscriber
{
    public function __construct(
        private readonly OrderConfirmationMailer $confirmationMailer,
        private readonly StockManager $stockManager,
    ) {
    }

    #[AsEventListener(event: 'workflow.order_process.completed.pay')]
    public function onOrderPaid(CompletedEvent $event): void
    {
        /** @var Order $order */
        $order = $event->getSubject();

        $this->stockManager->recordSale($order);

        if (true !== ($event->getContext()['fixtures'] ?? false)) {
            $this->confirmationMailer->schedule($order);
        }
    }
}
