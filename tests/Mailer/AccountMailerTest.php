<?php

declare(strict_types=1);

namespace App\Tests\Mailer;

use App\Factory\UserFactory;
use App\Mailer\AccountMailer;
use Psr\Log\AbstractLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Translation\Translator;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AccountMailerTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    /**
     * @return object{entrees: list<array{string, string, array<string, mixed>}>}&AbstractLogger
     */
    private function journal(): object
    {
        return new class extends AbstractLogger {
            /** @var list<array{string, string, array<string, mixed>}> */
            public array $entrees = [];

            public function log(mixed $level, string|\Stringable $message, array $context = []): void
            {
                $this->entrees[] = [(string) $level, (string) $message, $context];
            }
        };
    }

    private function mailerQuiEchoue(): MailerInterface
    {
        return new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                throw new \RuntimeException('Échec SMTP pour secret.client@exemple.test');
            }
        };
    }

    public function testLEmailDeChangementDeMotDePasseEstEnvoyeAuClient(): void
    {
        self::bootKernel();
        $client = UserFactory::createOne(['email' => 'camille@exemple.test', 'firstName' => 'Camille', 'lastName' => 'Dupont']);

        self::getContainer()->get(AccountMailer::class)->sendPasswordChanged($client);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailHeaderSame($email, 'to', 'camille@exemple.test');
        self::assertEmailHeaderSame($email, 'subject', 'Votre mot de passe a été modifié');
        self::assertEmailTextBodyContains($email, 'Bonjour Camille Dupont,');
        self::assertEmailHtmlBodyContains($email, 'Votre mot de passe a été modifié');
        self::assertEmailTextBodyContains($email, '/contact');
    }

    public function testUnEchecDEnvoiNEstPasPropageEtLeJournalNeContientNiMessageNiAdresse(): void
    {
        self::bootKernel();
        $client = UserFactory::createOne(['email' => 'secret.client@exemple.test']);
        $journal = $this->journal();
        $mailer = new AccountMailer($this->mailerQuiEchoue(), $journal, 'Boutique <boutique@exemple.test>', new Translator('fr'));

        $mailer->sendPasswordChanged($client);

        self::assertCount(1, $journal->entrees, 'Un seul log d\'erreur attendu.');
        self::assertSame('error', $journal->entrees[0][0]);
        $texte = json_encode($journal->entrees, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('secret.client@exemple.test', $texte, "L'adresse du client ne doit pas être journalisée.");
        self::assertStringNotContainsString('Échec SMTP', $texte, "Le message de l'exception ne doit pas être journalisé.");
        self::assertSame(\RuntimeException::class, $journal->entrees[0][2]['exception_class']);
        self::assertSame('password_changed', $journal->entrees[0][2]['type']);
        self::assertSame((string) $client->getId(), $journal->entrees[0][2]['user']);
    }

    public function testUneAdresseInvalideEstRattrapeeSansEnvoi(): void
    {
        self::bootKernel();
        $client = UserFactory::createOne(['email' => 'adresse invalide']);
        $journal = $this->journal();
        $mailer = new AccountMailer(self::getContainer()->get(MailerInterface::class), $journal, 'Boutique <boutique@exemple.test>', new Translator('fr'));

        $mailer->sendPasswordChanged($client);

        self::assertEmailCount(0);
        self::assertCount(1, $journal->entrees, "L'échec de construction est journalisé, pas propagé.");
    }
}
