<?php

declare(strict_types=1);

namespace App\Mailer;

use App\Entity\Order;
use App\Enum\OrderEmail;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Emails transactionnels de commande (confirmation, expédition, annulation, remboursement) :
 * programmés pendant la transaction, envoyés après le commit.
 */
final class OrderMailer implements ResetInterface
{
    /** @var list<array{Order, OrderEmail}> */
    private array $scheduled = [];

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.mailer_from%')] private readonly string $from,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function schedule(Order $order, OrderEmail $type): void
    {
        $this->scheduled[] = [$order, $type];
    }

    public function sendScheduled(): void
    {
        $scheduled = $this->scheduled;
        $this->scheduled = [];

        foreach ($scheduled as [$order, $type]) {
            try {
                // Langue du client (et non celle de la requête : l'email peut partir d'une action admin).
                $locale = $order->getCustomer()->getLocale();
                $email = (new TemplatedEmail())
                    ->from($this->from)
                    ->to($order->getCustomer()->getEmail())
                    ->locale($locale)
                    ->subject($this->translator->trans($type->subjectKey(), $type->subjectParameters($order), null, $locale))
                    ->htmlTemplate($type->template().'.html.twig')
                    ->textTemplate($type->template().'.txt.twig')
                    ->context(['order' => $order]);

                $this->mailer->send($email);
            } catch (\Throwable $exception) {
                // L'opération reste validée : on journalise sans message (il peut contenir l'adresse du client).
                $this->logger->error('Échec d\'envoi de l\'email « {type} » de la commande {order}.', [
                    'type' => $type->value,
                    'order' => (string) $order->getId(),
                    'exception_class' => $exception::class,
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
