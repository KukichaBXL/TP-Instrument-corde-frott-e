<?php

declare(strict_types=1);

namespace App\Mailer;

use App\Dto\ContactMessage;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Transmet un message de contact à la maison. Destinataire fixe, aucune copie à l'expéditeur, aucun stockage.
 */
final class ContactMailer
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.mailer_from%')] private readonly string $from,
        #[Autowire('%app.contact_to%')] private readonly string $contactTo,
    ) {
    }

    public function send(ContactMessage $message): bool
    {
        try {
            // Caractères de contrôle retirés du nom affiché (défense en profondeur contre l'injection d'en-têtes).
            $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $message->name));

            $email = (new TemplatedEmail())
                ->from($this->from)
                ->to($this->contactTo)
                ->replyTo(new Address($message->email, $name))
                ->subject('Message du site : '.$message->subject)
                ->htmlTemplate('emails/contact.html.twig')
                ->textTemplate('emails/contact.txt.twig')
                ->context(['contact' => $message]);

            $this->mailer->send($email);

            return true;
        } catch (\Throwable $exception) {
            // Ni message d'exception ni données saisies dans le journal (ils peuvent contenir l'adresse de l'expéditeur).
            $this->logger->error("Échec d'envoi d'un message du formulaire de contact.", [
                'exception_class' => $exception::class,
            ]);

            return false;
        }
    }
}
