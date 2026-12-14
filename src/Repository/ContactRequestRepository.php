<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ContactRequest;
use App\Enum\ContactRequestStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ContactRequest>
 */
class ContactRequestRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ContactRequest::class);
    }

    public function countNew(): int
    {
        return $this->count(['status' => ContactRequestStatus::New]);
    }

    /** Nombre de messages créés avant la date donnée. */
    public function countOlderThan(\DateTimeImmutable $limit): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->where('c.createdAt < :limit')
            ->setParameter('limit', $limit)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Supprime les messages créés avant la date donnée ; retourne le nombre supprimé. */
    public function deleteOlderThan(\DateTimeImmutable $limit): int
    {
        return (int) $this->createQueryBuilder('c')
            ->delete()
            ->where('c.createdAt < :limit')
            ->setParameter('limit', $limit)
            ->getQuery()
            ->execute();
    }
}
