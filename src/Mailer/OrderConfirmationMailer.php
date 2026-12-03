<?php

declare(strict_types=1);

namespace App\Mailer;

use App\Entity\Order;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Email de confirmation de commande : programmé pendant la transaction, envoyé après le commit.
 */
final class OrderConfirmationMailer implements ResetInterface
{
    /** @var list<Order> */
    private array $scheduled = [];

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.mailer_from%')] private readonly string $from,
    ) {
    }

    public function schedule(Order $order): void
    {
        $this->scheduled[] = $order;
    }

    public function sendScheduled(): void
    {
        $orders = $this->scheduled;
        $this->scheduled = [];

        foreach ($orders as $order) {
            $email = (new TemplatedEmail())
                ->from($this->from)
                ->to($order->getCustomer()->getEmail())
                ->subject('Confirmation de votre commande du '.$order->getCreatedAt()->format('d/m/Y'))
                ->htmlTemplate('emails/order_confirmation.html.twig')
                ->textTemplate('emails/order_confirmation.txt.twig')
                ->context(['order' => $order]);

            try {
                $this->mailer->send($email);
            } catch (TransportExceptionInterface $exception) {
                // Le paiement reste validé : on journalise sans données personnelles.
                $this->logger->error('Échec d\'envoi de l\'email de confirmation de la commande {order}.', [
                    'order' => (string) $order->getId(),
                    'exception' => $exception,
                ]);
            }
        }
    }

    public function discardScheduled(): void
    {
        $this->scheduled = [];
    }

    public function reset(): void
    {
        $this->discardScheduled();
    }
}
