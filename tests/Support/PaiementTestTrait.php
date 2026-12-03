<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Montage commun aux tests de paiement : commande en attente, relecture en base.
 */
trait PaiementTestTrait
{
    private function creerProduit(string $nom = 'Violon A', int $prix = 29900, int $stock = 5): Product
    {
        return ProductFactory::createOne(['name' => $nom, 'priceInCents' => $prix, 'stock' => $stock, 'imageFilename' => 'violon.jpg']);
    }

    /**
     * @param list<array{Product, int}> $lignes paires [produit, quantité]
     */
    private function creerCommande(User $client, array $lignes, OrderStatus $statut = OrderStatus::PendingPayment): Order
    {
        return OrderFactory::new(['customer' => $client])->withLignes($lignes)->withStatut($statut)->create();
    }

    /** Vide l'identity map pour relire l'état réel de la base. */
    private function em(): EntityManagerInterface
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em;
    }

    private function statutEnBase(Uuid $id): OrderStatus
    {
        return $this->em()->find(Order::class, $id)->getStatus();
    }

    private function stockEnBase(Uuid $id): int
    {
        return $this->em()->find(Product::class, $id)->getStock();
    }
}
