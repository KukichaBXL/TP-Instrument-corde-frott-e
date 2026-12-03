<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Mailer\OrderConfirmationMailer;
use App\Repository\ProductRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Interprète le résultat d'un paiement, quelle que soit la passerelle.
 * Verrouille la commande (puis les produits) pour rendre le rejeu et le double clic inoffensifs.
 */
final class PaymentResultHandler
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Target('order_process')] private readonly WorkflowInterface $orderProcess,
        private readonly OrderConfirmationMailer $confirmationMailer,
        private readonly ProductRepository $productRepository,
    ) {
    }

    public function handle(Order $order, PaymentResult $result): PaymentOutcome
    {
        try {
            $outcome = $this->entityManager->wrapInTransaction(
                fn (): PaymentOutcome => $this->process($order, $result),
            );
        } catch (\Throwable $exception) {
            $this->confirmationMailer->discardScheduled();

            throw $exception;
        }

        // Après le commit : aucun email pour un paiement non validé.
        if (PaymentOutcome::Paid === $outcome) {
            $this->confirmationMailer->sendScheduled();
        } else {
            $this->confirmationMailer->discardScheduled();
        }

        return $outcome;
    }

    private function process(Order $order, PaymentResult $result): PaymentOutcome
    {
        // Verrou SELECT ... FOR UPDATE et relecture du statut en base.
        $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);

        if (OrderStatus::PendingPayment !== $order->getStatus()) {
            return PaymentOutcome::NotPayable;
        }

        if (PaymentResult::Failure === $result) {
            return PaymentOutcome::Failed;
        }

        if (PaymentResult::Abandon === $result) {
            $this->orderProcess->apply($order, 'cancel');

            return PaymentOutcome::Cancelled;
        }

        if (!$this->lockAndCheckStock($order)) {
            return PaymentOutcome::OutOfStock;
        }

        $this->orderProcess->apply($order, 'pay');

        return PaymentOutcome::Paid;
    }

    /**
     * Verrouille les produits triés par identifiant (évite les interblocages) puis vérifie les stocks.
     */
    private function lockAndCheckStock(Order $order): bool
    {
        $ids = [];
        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            if (null === $product) {
                return false;
            }
            $ids[$product->getId()->toRfc4122()] = $product->getId();
        }

        // Une seule requête verrouillée ; un produit supprimé entre-temps est absent du résultat.
        $locked = $this->productRepository->lockByIds(array_values($ids));

        foreach ($order->getItems() as $item) {
            $key = $item->getProduct()->getId()->toRfc4122();
            if (!isset($locked[$key]) || $locked[$key]->getStock() < $item->getQuantity()) {
                return false;
            }
        }

        return true;
    }
}
