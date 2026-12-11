<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Product;
use App\Entity\StockMovement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StockMovement>
 */
class StockMovementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StockMovement::class);
    }

    /**
     * Derniers mouvements d'un produit, du plus récent au plus ancien.
     *
     * @return list<StockMovement>
     */
    public function findLatestByProduct(Product $product, int $limit = 20): array
    {
        /** @var list<StockMovement> $movements */
        $movements = $this->createQueryBuilder('m')
            ->where('m.product = :product')
            ->setParameter('product', $product->getId(), 'uuid')
            ->orderBy('m.createdAt', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $movements;
    }
}
