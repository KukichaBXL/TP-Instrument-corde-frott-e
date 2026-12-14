<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ContactMessage;
use App\Entity\ContactRequest;
use App\Entity\User;
use App\Mailer\ContactMailer;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Enregistre un message de contact puis le transmet à la maison : le message est stocké
 * (et `flush`é) avant l'email, un échec SMTP n'est donc pas une erreur pour le visiteur.
 */
final class ContactRequestHandler
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ContactMailer $mailer,
    ) {
    }

    public function submit(ContactMessage $message, ?User $customer = null): void
    {
        $request = new ContactRequest($message->name, $message->email, $message->subject, $message->message, $customer);
        $this->entityManager->persist($request);
        $this->entityManager->flush();

        // Le ContactMailer journalise lui-même l'échec (sans message d'exception) et retourne false.
        if ($this->mailer->send($message)) {
            $request->markNotified();
            $this->entityManager->flush();
        }
    }
}
