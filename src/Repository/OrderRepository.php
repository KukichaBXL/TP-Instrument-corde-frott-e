<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Order>
 */
class OrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Order::class);
    }

    /**
     * Commandes d'un client, les plus récentes d'abord.
     *
     * @return list<Order>
     */
    public function findByCustomer(User $customer): array
    {
        return $this->createQueryBuilder('o')
            ->andWhere('o.customer = :customer')
            ->setParameter('customer', $customer->getId(), 'uuid')
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Dernières commandes d'un client, les plus récentes d'abord.
     *
     * @return list<Order>
     */
    public function findLatestByCustomer(User $customer, int $limit): array
    {
        return $this->createQueryBuilder('o')
            ->andWhere('o.customer = :customer')
            ->setParameter('customer', $customer->getId(), 'uuid')
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Nombre de commandes dans un statut donné (comptage SQL, aucune entité chargée).
     */
    public function countByStatus(OrderStatus $status): int
    {
        return (int) $this->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->andWhere('o.status = :status')
            ->setParameter('status', $status->value)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Somme des totaux (en centimes, entier) des commandes dans l'un des statuts donnés.
     *
     * @param list<OrderStatus> $statuses
     */
    public function sumTotalInCentsByStatuses(array $statuses): int
    {
        if ([] === $statuses) {
            return 0;
        }

        $somme = $this->createQueryBuilder('o')
            ->select('COALESCE(SUM(o.totalInCents), 0)')
            ->andWhere('o.status IN (:statuses)')
            ->setParameter('statuses', array_map(static fn (OrderStatus $s): string => $s->value, $statuses), ArrayParameterType::STRING)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $somme;
    }

    /**
     * Dernières commandes, client chargé dans la même requête.
     *
     * @return list<Order>
     */
    public function findLatest(int $limit): array
    {
        return $this->createQueryBuilder('o')
            ->addSelect('c')
            ->innerJoin('o.customer', 'c')
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
