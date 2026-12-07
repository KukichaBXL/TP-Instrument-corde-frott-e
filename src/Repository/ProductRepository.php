<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Product;
use App\Enum\InstrumentCategory;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * Produits du catalogue, du plus récent au plus ancien, avec filtre optionnel par catégorie.
     *
     * @return Paginator<Product>
     */
    public function findCatalogue(?InstrumentCategory $category, int $page, int $perPage): Paginator
    {
        $qb = $this->createQueryBuilder('p')
            ->orderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        if (null !== $category) {
            $qb->andWhere('p.category = :category')->setParameter('category', $category);
        }

        return new Paginator($qb, false);
    }

    /**
     * Nombre de produits en rupture (stock à 0).
     */
    public function countOutOfStock(): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->andWhere('p.stock = 0')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Accessoires dont le stock est inférieur ou égal au seuil, les plus dégarnis d'abord.
     * Les instruments et archets sont des pièces uniques (stock 1 normal) : ils sont exclus.
     *
     * @return list<Product>
     */
    public function findAccessoriesLowStock(int $threshold, int $limit): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.category = :category')
            ->andWhere('p.stock <= :threshold')
            ->setParameter('category', InstrumentCategory::Accessory)
            ->setParameter('threshold', $threshold)
            ->orderBy('p.stock', 'ASC')
            ->addOrderBy('p.name', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Sélection d'exception : produits mis en avant et en stock, du plus récent au plus ancien.
     *
     * @return list<Product>
     */
    public function findFeatured(int $limit = 4): array
    {
        /** @var list<Product> $products */
        $products = $this->createQueryBuilder('p')
            ->where('p.featured = true')
            ->andWhere('p.stock > 0')
            ->orderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $products;
    }

    /**
     * Charge des produits en une seule requête, indexés par UUID au format RFC 4122.
     *
     * @param list<Uuid> $ids
     *
     * @return array<string, Product>
     */
    public function findIndexedByIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        /** @var list<Product> $found */
        $found = $this->createQueryBuilder('p')
            ->where('p.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (Uuid $id): string => $id->toBinary(), $ids), ArrayParameterType::BINARY)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($found as $product) {
            $indexed[$product->getId()->toRfc4122()] = $product;
        }

        return $indexed;
    }

    /**
     * Verrouille (SELECT ... FOR UPDATE) et relit en base les produits demandés,
     * dans l'ordre des identifiants (évite les interblocages). À appeler dans une transaction.
     *
     * @param list<Uuid> $ids
     *
     * @return array<string, Product> produits trouvés, indexés par UUID RFC 4122
     */
    public function lockByIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        /** @var list<Product> $found */
        $found = $this->createQueryBuilder('p')
            ->where('p.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (Uuid $id): string => $id->toBinary(), $ids), ArrayParameterType::BINARY)
            ->orderBy('p.id', 'ASC')
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();

        $indexed = [];
        foreach ($found as $product) {
            $indexed[$product->getId()->toRfc4122()] = $product;
        }

        return $indexed;
    }
}
