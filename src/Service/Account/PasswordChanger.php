<?php

declare(strict_types=1);

namespace App\Service\Account;

use App\Entity\User;
use App\Mailer\AccountMailer;
use App\Repository\ResetPasswordRequestRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Change le mot de passe d'un client (le mot de passe actuel ou le jeton de réinitialisation est vérifié
 * en amont), supprime ses demandes de réinitialisation en cours, puis le prévient par email.
 * Les autres sessions sont fermées par le rafraîchissement du jeton de sécurité.
 */
final class PasswordChanger
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EntityManagerInterface $entityManager,
        private readonly AccountMailer $mailer,
        private readonly ResetPasswordRequestRepository $resetRequests,
    ) {
    }

    public function change(User $user, #[\SensitiveParameter] string $newPlainPassword): void
    {
        $user->setPassword($this->passwordHasher->hashPassword($user, $newPlainPassword));
        // Un lien de réinitialisation déjà envoyé ne doit plus pouvoir écraser ce nouveau mot de passe.
        $this->resetRequests->removeRequests($user);
        $this->entityManager->flush();

        // Après le flush : un échec d'envoi ne remet pas en cause le changement.
        $this->mailer->sendPasswordChanged($user);
    }
}
