<?php

declare(strict_types=1);

namespace App\Doctrine;

use App\Entity\Product;
use App\Entity\User;
use App\Service\Stock\StockManager;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Journalise le stock saisi à la création d'un produit (back-office, fixtures Foundry).
 * `prePersist` est déclenché par `persist()`, avant le flush.
 */
#[AsEntityListener(event: Events::prePersist, entity: Product::class, lazy: true)]
final class ProductInitialStockListener
{
    public function __construct(
        private readonly StockManager $stockManager,
        private readonly Security $security,
    ) {
    }

    public function __invoke(Product $product, PrePersistEventArgs $event): void
    {
        $user = $this->security->getUser();

        $this->stockManager->recordInitial($product, $user instanceof User ? $user : null);
    }
}
