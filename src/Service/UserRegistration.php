<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Service\Account\EmailVerifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Inscription d'un client : hachage du mot de passe, persistance, puis envoi du lien de confirmation de l'adresse.
 */
final class UserRegistration
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EntityManagerInterface $entityManager,
        private readonly EmailVerifier $emailVerifier,
    ) {
    }

    public function register(User $user, #[\SensitiveParameter] string $plainPassword): void
    {
        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        // Après le flush : un échec d'envoi ne remet pas en cause l'inscription (renvoi possible depuis le compte).
        $this->emailVerifier->sendVerification($user);
    }
}
