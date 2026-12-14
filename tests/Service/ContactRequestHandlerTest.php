<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\ContactMessage;
use App\Entity\ContactRequest;
use App\Mailer\ContactMailer;
use App\Service\ContactRequestHandler;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ContactRequestHandlerTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function message(): ContactMessage
    {
        return new ContactMessage('Camille', 'camille@client.test', 'Location', 'Bonjour, une location est-elle possible ?');
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testLeMessageEstStockeEtFlushAvantLEnvoiDeLEmail(): void
    {
        $em = $this->em();
        $vuAvantEnvoi = null;
        $mailer = new class($em, $vuAvantEnvoi) implements MailerInterface {
            public function __construct(private readonly EntityManagerInterface $em, public ?int &$compte)
            {
            }

            public function send(RawMessage $message, ?\Symfony\Component\Mailer\Envelope $envelope = null): void
            {
                $this->compte = $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM contact_request');
            }
        };
        $handler = new ContactRequestHandler($em, new ContactMailer($mailer, new NullLogger(), 'from@exemple.test', 'maison@exemple.test'));

        $handler->submit($this->message());

        self::assertSame(1, (int) $vuAvantEnvoi, 'Le message doit déjà être en base quand l\'email part.');
        self::assertTrue($em->getRepository(ContactRequest::class)->findAll()[0]->isNotified());
    }

    public function testUnEchecDuMailerLaisseLeMessageStockeNonNotifie(): void
    {
        $mailer = new class implements MailerInterface {
            public function send(RawMessage $message, ?\Symfony\Component\Mailer\Envelope $envelope = null): void
            {
                throw new TransportException('SMTP indisponible');
            }
        };
        $em = $this->em();
        $handler = new ContactRequestHandler($em, new ContactMailer($mailer, new NullLogger(), 'from@exemple.test', 'maison@exemple.test'));

        $handler->submit($this->message());

        $em->clear();
        $messages = $em->getRepository(ContactRequest::class)->findAll();
        self::assertCount(1, $messages);
        self::assertFalse($messages[0]->isNotified());
    }
}
