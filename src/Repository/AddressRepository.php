<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Address;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Address>
 */
class AddressRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Address::class);
    }

    /**
     * Adresses d'un client : par défaut d'abord, puis les plus récentes.
     *
     * @return list<Address>
     */
    public function findByOwner(User $owner): array
    {
        return $this->createOwnedByQueryBuilder($owner)->getQuery()->getResult();
    }

    public function countByOwner(User $owner): int
    {
        return (int) $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->andWhere('a.owner = :owner')
            ->setParameter('owner', $owner->getId(), 'uuid')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findDefaultByOwner(User $owner): ?Address
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.owner = :owner')
            ->andWhere('a.isDefault = true')
            ->setParameter('owner', $owner->getId(), 'uuid')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Adresse la plus récente d'un client, hors celle indiquée (réattribution de l'adresse par défaut).
     */
    public function findMostRecentByOwnerExcept(User $owner, Address $excluded): ?Address
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.owner = :owner')
            ->andWhere('a.id != :excluded')
            ->setParameter('owner', $owner->getId(), 'uuid')
            ->setParameter('excluded', $excluded->getId(), 'uuid')
            ->orderBy('a.createdAt', 'DESC')
            ->addOrderBy('a.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Requête limitée aux adresses d'un client (choix du checkout : un identifiant étranger n'en fait pas partie).
     */
    public function createOwnedByQueryBuilder(User $owner): QueryBuilder
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.owner = :owner')
            ->setParameter('owner', $owner->getId(), 'uuid')
            ->orderBy('a.isDefault', 'DESC')
            ->addOrderBy('a.createdAt', 'DESC')
            ->addOrderBy('a.id', 'DESC');
    }
}
