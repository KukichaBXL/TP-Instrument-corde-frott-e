<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Address;
use App\Entity\User;
use App\Exception\AddressBookException;
use App\Repository\AddressRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Carnet d'adresses d'un client : seul point d'accès à l'adresse par défaut (au plus une par client)
 * et au plafond d'adresses.
 */
final class AddressBook
{
    public const int MAX_ADDRESSES = 10;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AddressRepository $addresses,
    ) {
    }

    /**
     * Enregistre une nouvelle adresse ; la première du client devient celle par défaut.
     *
     * @throws AddressBookException plafond atteint (rien n'est écrit)
     */
    public function add(User $owner, Address $address): void
    {
        $added = $this->entityManager->wrapInTransaction(function () use ($owner, $address): bool {
            // Verrou sur le client : sérialise les ajouts concurrents (plafond et adresse par défaut).
            $this->entityManager->lock($owner, LockMode::PESSIMISTIC_WRITE);

            $count = $this->addresses->countByOwner($owner);
            if ($count >= self::MAX_ADDRESSES) {
                return false;
            }

            $address->markAsDefault(0 === $count);
            $this->entityManager->persist($address);

            return true;
        });

        if (!$added) {
            throw AddressBookException::limitReached(self::MAX_ADDRESSES);
        }
    }

    /**
     * Met à jour une adresse existante (déjà modifiée par le formulaire).
     */
    public function save(Address $address): void
    {
        $this->entityManager->flush();
    }

    /**
     * Fait de cette adresse l'adresse par défaut de son propriétaire (les autres cessent de l'être).
     */
    public function setDefault(Address $address): void
    {
        $this->entityManager->wrapInTransaction(function () use ($address): void {
            $this->entityManager->lock($address->getOwner(), LockMode::PESSIMISTIC_WRITE);

            foreach ($this->addresses->findByOwner($address->getOwner()) as $candidate) {
                $candidate->markAsDefault($candidate->getId()->equals($address->getId()));
            }
        });
    }

    /**
     * Supprime l'adresse ; si c'était celle par défaut, la plus récente restante la remplace.
     */
    public function remove(Address $address): void
    {
        $this->entityManager->wrapInTransaction(function () use ($address): void {
            $owner = $address->getOwner();
            $this->entityManager->lock($owner, LockMode::PESSIMISTIC_WRITE);

            $wasDefault = $address->isDefault();
            $successor = $wasDefault ? $this->addresses->findMostRecentByOwnerExcept($owner, $address) : null;

            $this->entityManager->remove($address);
            $successor?->markAsDefault(true);
        });
    }
}
