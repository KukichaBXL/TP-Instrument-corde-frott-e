<?php

declare(strict_types=1);

namespace App\Service\Account;

use App\Entity\User;
use App\Mailer\AccountMailer;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * Changement d'adresse e-mail en deux temps : demande (mot de passe vérifié en amont) puis confirmation par un lien
 * signé envoyé à la nouvelle adresse. L'usage unique vient du `pending_email` : une fois vidé ou remplacé, la
 * signature ne correspond plus.
 */
final class EmailChangeService
{
    public function __construct(
        private readonly VerifyEmailHelperInterface $helper,
        private readonly AccountMailer $mailer,
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Enregistre l'adresse en attente et envoie le lien à cette adresse. Si elle appartient déjà à un compte, rien
     * n'est envoyé ni écrit : l'appelant affiche le même message dans tous les cas (anti-énumération).
     */
    public function request(User $user, string $newEmail): void
    {
        $newEmail = mb_strtolower(trim($newEmail));

        if ('' === $newEmail || $newEmail === $user->getEmail() || null !== $this->users->findOneBy(['email' => $newEmail])) {
            return;
        }

        $user->setPendingEmail($newEmail);
        $this->entityManager->flush();

        $signature = $this->helper->generateSignature('app_account_email_confirm', (string) $user->getId(), $newEmail);
        $this->mailer->sendEmailChangeConfirmation($user, $newEmail, $signature);
    }

    /**
     * Valide le lien contre l'identifiant et l'adresse en attente, puis bascule l'adresse du compte.
     */
    public function confirm(User $user, Request $request): EmailChangeResult
    {
        $pending = $user->getPendingEmail();
        if (null === $pending) {
            return EmailChangeResult::Invalid;
        }

        try {
            $this->helper->validateEmailConfirmationFromRequest($request, (string) $user->getId(), $pending);
        } catch (VerifyEmailExceptionInterface) {
            return EmailChangeResult::Invalid;
        }

        // Unicité revérifiée : l'adresse a pu être prise depuis la demande.
        $owner = $this->users->findOneBy(['email' => $pending]);
        if (null !== $owner && !$owner->getId()->equals($user->getId())) {
            $user->setPendingEmail(null);
            $this->entityManager->flush();

            return EmailChangeResult::Taken;
        }

        $oldEmail = $user->getEmail();
        $user->setEmail($pending)->setPendingEmail(null)->setVerified(true);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            // Course entre deux confirmations : l'EntityManager est fermé, on remet l'objet en l'état et on
            // efface l'adresse en attente directement en base.
            $user->setEmail($oldEmail)->setPendingEmail(null);
            $this->entityManager->getConnection()->executeStatement(
                'UPDATE user SET pending_email = NULL WHERE id = :id',
                ['id' => $user->getId()->toBinary()],
            );

            return EmailChangeResult::Taken;
        }

        // Après le flush : un échec d'envoi ne remet pas en cause le changement.
        $this->mailer->sendEmailChanged($user, $oldEmail);

        return EmailChangeResult::Confirmed;
    }
}
