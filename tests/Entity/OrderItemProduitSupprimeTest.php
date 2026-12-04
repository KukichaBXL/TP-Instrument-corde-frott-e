<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Intégration : le snapshot d'une ligne survit à la modification ou à la suppression du produit.
 */
final class OrderItemProduitSupprimeTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testLaSuppressionDuProduitMetLaReferenceANullEtConserveLeSnapshot(): void
    {
        $produit = ProductFactory::createOne(['name' => 'Violon A', 'priceInCents' => 29900, 'stock' => 5, 'imageFilename' => 'violon.jpg']);
        $commande = OrderFactory::new(['customer' => UserFactory::createOne()])->withLignes([[$produit, 2]])->create();
        $commandeId = $commande->getId();
        $produitId = $produit->getId();

        $em = $this->em();
        $em->remove($em->find(Product::class, $produitId));
        $em->flush();
        $em->clear();

        self::assertNull($em->find(Product::class, $produitId), 'Le produit doit être supprimé.');
        $relue = $em->find(Order::class, $commandeId);
        self::assertCount(1, $relue->getItems(), 'La ligne de commande doit survivre à la suppression du produit.');
        /** @var OrderItem $ligne */
        $ligne = $relue->getItems()->first();
        self::assertNull($ligne->getProduct(), 'ON DELETE SET NULL : la référence doit être nulle.');
        self::assertSame('Violon A', $ligne->getProductName());
        self::assertSame('violon.jpg', $ligne->getProductImage());
        self::assertSame(29900, $ligne->getUnitPriceInCents());
        self::assertSame(59800, $relue->getTotalInCents(), 'Le total doit rester intact.');
    }

    public function testLeSnapshotEnBaseResteFigeApresModificationDuProduit(): void
    {
        $produit = ProductFactory::createOne(['name' => 'Violon A', 'priceInCents' => 29900, 'stock' => 5, 'imageFilename' => 'violon.jpg']);
        $commande = OrderFactory::new(['customer' => UserFactory::createOne()])->withLignes([[$produit, 1]])->create();
        $commandeId = $commande->getId();
        $produitId = $produit->getId();

        $em = $this->em();
        $em->clear();
        $modifie = $em->find(Product::class, $produitId);
        $modifie->setName('Violon B')->setPriceInCents(1)->setImageFilename('autre.jpg');
        $em->flush();
        $em->clear();

        $ligne = $em->find(Order::class, $commandeId)->getItems()->first();
        self::assertSame('Violon A', $ligne->getProductName(), 'Le nom archivé ne doit pas suivre le produit.');
        self::assertSame('violon.jpg', $ligne->getProductImage());
        self::assertSame(29900, $ligne->getUnitPriceInCents(), 'Le prix archivé ne doit pas suivre le produit.');
        self::assertSame('Violon B', $ligne->getProduct()->getName(), 'La référence pointe bien vers le produit modifié.');
    }
}
