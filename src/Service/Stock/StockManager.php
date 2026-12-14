<?php

declare(strict_types=1);

namespace App\Service\Stock;

use App\Dto\Admin\StockAdjustment;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\StockMovement;
use App\Entity\User;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Seul point de modification du stock après la création d'un produit : chaque variation est journalisée
 * (StockMovement) dans la même unité de travail que la modification.
 *
 * `recordSale()` ne verrouille rien : l'appelant (paiement) a déjà verrouillé les produits.
 * `restockOrder()` et `adjust()` verrouillent eux-mêmes les produits (verrou tenu jusqu'à la fin de la transaction de l'appelant ; sans transaction, rien n'est verrouillé).
 */
final class StockManager
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductRepository $productRepository,
    ) {
    }

    /**
     * Mouvement initial d'un produit en cours de création (stock saisi > 0). N'altère pas le stock.
     */
    public function recordInitial(Product $product, ?User $author = null): void
    {
        if ($product->getStock() < 1) {
            return;
        }

        $this->entityManager->persist(StockMovement::initial($product, $product->getStock(), $this->managedAuthor($author)));
    }

    /**
     * Retire du stock les quantités d'une commande payée (lignes dont le produit existe encore).
     */
    public function recordSale(Order $order): void
    {
        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            if (null === $product) {
                continue;
            }

            $product->decreaseStock($item->getQuantity());
            $this->entityManager->persist(
                StockMovement::sale($product, $item->getQuantity(), $product->getStock(), $order),
            );
        }
    }

    /**
     * Remet en stock les quantités d'une commande remboursée.
     *
     * Verrouille et relit les produits (triés par identifiant, après le verrou de la commande pris par
     * l'appelant) : seuls les produits encore présents en base sont remis en stock, les lignes dont
     * le produit a disparu (supprimé entre-temps) sont ignorées.
     */
    public function restockOrder(Order $order): void
    {
        $ids = [];
        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            if (null !== $product) {
                $ids[$product->getId()->toRfc4122()] = $product->getId();
            }
        }
        if ([] === $ids) {
            return;
        }

        // Sans transaction de l'appelant (fixtures : commande pas encore flushée, aucune concurrence), un verrou
        // serait impossible et la relecture écraserait les modifications en mémoire : produits courants conservés.
        $locked = $this->entityManager->getConnection()->isTransactionActive()
            ? $this->productRepository->lockByIds(array_values($ids))
            : null;

        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            if (null !== $product && null !== $locked) {
                $product = $locked[$product->getId()->toRfc4122()] ?? null;
            }
            if (null === $product) {
                continue;
            }

            $product->increaseStock($item->getQuantity());
            $this->entityManager->persist(
                StockMovement::refundRestock($product, $item->getQuantity(), $product->getStock(), $order),
            );
        }
    }

    /**
     * Ajustement manuel : transaction propre, produit verrouillé et relu avant le contrôle des bornes.
     */
    public function adjust(Product $product, StockAdjustment $data, User $author): StockAdjustmentOutcome
    {
        return $this->entityManager->wrapInTransaction(function () use ($product, $data, $author): StockAdjustmentOutcome {
            $locked = $this->productRepository->lockByIds([$product->getId()])[$product->getId()->toRfc4122()] ?? null;
            if (null === $locked) {
                return StockAdjustmentOutcome::ProductGone;
            }

            $after = $locked->getStock() + $data->delta;
            if ($after < 0) {
                return StockAdjustmentOutcome::WouldBeNegative;
            }
            if ($after > StockAdjustment::MAX_STOCK) {
                return StockAdjustmentOutcome::ExceedsMaximum;
            }

            if ($data->delta > 0) {
                $locked->increaseStock($data->delta);
            } else {
                $locked->decreaseStock(-$data->delta);
            }

            $comment = null !== $data->comment && '' !== trim($data->comment) ? trim($data->comment) : null;
            $this->entityManager->persist(
                StockMovement::adjustment($locked, $data->delta, $locked->getStock(), $data->reason ?? throw new \LogicException('Motif requis.'), $comment, $this->managedAuthor($author)),
            );

            return StockAdjustmentOutcome::Applied;
        });
    }

    /**
     * Référence gérée par l'unité de travail courante : l'utilisateur du jeton de sécurité peut venir
     * d'un autre gestionnaire d'entités (détaché), ce que Doctrine refuserait comme « nouvelle entité ».
     */
    private function managedAuthor(?User $author): ?User
    {
        if (null === $author || $this->entityManager->contains($author)) {
            return $author;
        }

        return $this->entityManager->getReference(User::class, $author->getId());
    }
}
