<?php

declare(strict_types=1);

namespace App\Tests\Service\Account;

use App\Entity\User;
use App\Mailer\AccountMailer;
use App\Repository\UserRepository;
use App\Service\Account\EmailChangeResult;
use App\Service\Account\EmailChangeService;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Translation\Translator;
use SymfonyCasts\Bundle\VerifyEmail\Model\VerifyEmailSignatureComponents;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * Cas limites de la confirmation de changement d'e-mail, avec des doublures : la course entre deux confirmations
 * (contrainte d'unicité violée au `flush`) n'est pas reproductible de façon fiable avec une vraie base.
 *
 * L'assistant du bundle est final et son interface n'expose pas `validateEmailConfirmationFromRequest()` que le
 * service appelle : une doublure écrite à la main (qui accepte tous les liens) remplace donc un mock.
 */
final class EmailChangeServiceTest extends TestCase
{
    private MockObject&MailerInterface $mailer;
    private Stub&UserRepository $users;
    private MockObject&EntityManagerInterface $entityManager;
    private EmailChangeService $service;

    protected function setUp(): void
    {
        $assistant = new class implements VerifyEmailHelperInterface {
            /**
             * @param array<string, mixed> $extraParams
             */
            public function generateSignature(string $routeName, string $userId, string $userEmail, array $extraParams = []): VerifyEmailSignatureComponents
            {
                throw new \LogicException('Non utilisé dans ce test.');
            }

            public function validateEmailConfirmation(string $signedUrl, string $userId, string $userEmail): void
            {
            }

            public function validateEmailConfirmationFromRequest(Request $request, string $userId, string $userEmail): void
            {
            }
        };
        $this->mailer = $this->createMock(MailerInterface::class);
        $this->mailer->expects(self::never())->method('send');
        $this->users = $this->createStub(UserRepository::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);

        $this->service = new EmailChangeService(
            $assistant,
            new AccountMailer($this->mailer, new NullLogger(), 'boutique@exemple.test', new Translator('fr')),
            $this->users,
            $this->entityManager,
        );
    }

    private function utilisateur(): User
    {
        return (new User())->setEmail('ancienne@exemple.test')->setPendingEmail('nouvelle@exemple.test');
    }

    private function violationDUnicite(): UniqueConstraintViolationException
    {
        $pilote = new class('Doublon', '23000') extends \Exception implements DriverException {
            public function __construct(string $message, private readonly ?string $etatSql)
            {
                parent::__construct($message);
            }

            public function getSQLState(): ?string
            {
                return $this->etatSql;
            }
        };

        return new UniqueConstraintViolationException($pilote, null);
    }

    public function testUneViolationDUniciteAuFlushRenvoieTakenRemetLObjetEnEtatEtEffaceLAttenteEnBase(): void
    {
        $user = $this->utilisateur();
        $this->users->method('findOneBy')->willReturn(null);
        $this->entityManager->expects(self::once())->method('flush')->willThrowException($this->violationDUnicite());

        $connexion = $this->createMock(Connection::class);
        $connexion->expects(self::once())
            ->method('executeStatement')
            ->with(self::stringContains('pending_email = NULL'), self::callback(static fn (array $p): bool => $p['id'] === $user->getId()->toBinary()))
            ->willReturn(1);
        $this->entityManager->method('getConnection')->willReturn($connexion);

        $resultat = $this->service->confirm($user, new Request());

        self::assertSame(EmailChangeResult::Taken, $resultat);
        self::assertSame('ancienne@exemple.test', $user->getEmail(), 'L\'adresse du compte doit être remise en l\'état.');
        self::assertNull($user->getPendingEmail(), 'L\'adresse en attente doit être effacée.');
    }

    public function testSansAdresseEnAttenteLeLienEstInvalideSansToucherALaBase(): void
    {
        $user = (new User())->setEmail('ancienne@exemple.test');
        $this->entityManager->expects(self::never())->method('flush');

        self::assertSame(EmailChangeResult::Invalid, $this->service->confirm($user, new Request()));
    }

    public function testUneDemandeVersLAdresseActuelleNeFaitRien(): void
    {
        $user = (new User())->setEmail('ancienne@exemple.test');
        $this->entityManager->expects(self::never())->method('flush');

        $this->service->request($user, '  ANCIENNE@exemple.test ');

        self::assertNull($user->getPendingEmail());
    }
}
