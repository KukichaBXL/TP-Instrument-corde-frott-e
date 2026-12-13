<?php

declare(strict_types=1);

namespace App\Service\Account;

use App\Dto\ProfileData;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Met à jour le profil du client (prénom, nom, téléphone) ; une saisie vide efface la valeur.
 */
final class ProfileUpdater
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function update(User $user, ProfileData $data): void
    {
        $user
            ->setFirstName($data->firstName)
            ->setLastName($data->lastName)
            ->setPhone($data->phone);

        $this->entityManager->flush();
    }
}
