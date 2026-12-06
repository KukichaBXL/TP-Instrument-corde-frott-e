<?php

declare(strict_types=1);

namespace App\Tests\Mailer;

use App\Dto\ContactMessage;
use App\Mailer\ContactMailer;
use Psr\Log\AbstractLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class ContactMailerTest extends KernelTestCase
{
    public function testEnvoiVersLeDestinataireFixeAvecReplyTo(): void
    {
        self::bootKernel();
        $mailer = self::getContainer()->get(ContactMailer::class);

        $envoye = $mailer->send(new ContactMessage('Camille', 'camille@client.test', 'Location', 'Bonjour, une location est-elle possible ?'));

        self::assertTrue($envoye);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'to', 'maison@exemple.test');
        self::assertEmailAddressContains($email, 'reply-to', 'camille@client.test');
        self::assertSame("L'Âme & l'Archet", $email->getFrom()[0]->getName());
        self::assertEmailHeaderSame($email, 'subject', 'Message du site : Location');
    }

    public function testLeContenuSaisiEstEchappeDansLeHtml(): void
    {
        self::bootKernel();
        $mailer = self::getContainer()->get(ContactMailer::class);

        $mailer->send(new ContactMessage('Camille', 'camille@client.test', 'Autre', '<script>alert(1)</script> message'));

        self::assertEmailHtmlBodyNotContains(self::getMailerMessage(), '<script>');
    }

    public function testEchecDuTransportRetourneFalseSansMessageDansLeLog(): void
    {
        $mailerQuiEchoue = new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                throw new \RuntimeException('Échec SMTP pour secret@client.test');
            }
        };
        $logger = new class extends AbstractLogger {
            /** @var list<array{string, string, array<string, mixed>}> */
            public array $entrees = [];

            public function log(mixed $level, string|\Stringable $message, array $context = []): void
            {
                $this->entrees[] = [(string) $level, (string) $message, $context];
            }
        };
        $mailer = new ContactMailer($mailerQuiEchoue, $logger, 'Maison <boutique@exemple.test>', 'maison@exemple.test');

        $envoye = $mailer->send(new ContactMessage('Camille', 'secret@client.test', 'Autre', 'Un message de test.'));

        self::assertFalse($envoye);
        self::assertCount(1, $logger->entrees);
        $journal = json_encode($logger->entrees, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('secret@client.test', $journal);
        self::assertStringNotContainsString('Échec SMTP', $journal);
        self::assertSame(\RuntimeException::class, $logger->entrees[0][2]['exception_class']);
    }

    public function testUneAdresseInvalideRetourneFalse(): void
    {
        self::bootKernel();
        $mailer = self::getContainer()->get(ContactMailer::class);

        self::assertFalse($mailer->send(new ContactMessage('Camille', 'adresse invalide', 'Autre', 'Un message de test.')));
        self::assertEmailCount(0);
    }
}
