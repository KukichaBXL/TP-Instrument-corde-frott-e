<?php

declare(strict_types=1);

namespace App\Tests\Doctrine;

use App\Entity\StockMovement;
use App\Enum\StockMovementType;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ProductInitialStockListenerTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    /** @return list<StockMovement> */
    private function mouvements(): array
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(StockMovement::class)->findAll();
    }

    public function testLaCreationDUnProduitEnStockCreeUnMouvementInitial(): void
    {
        self::bootKernel();

        $produit = ProductFactory::createOne(['name' => 'Violoncelle', 'stock' => 6]);

        $mouvements = $this->mouvements();
        self::assertCount(1, $mouvements);
        self::assertSame(StockMovementType::Initial, $mouvements[0]->getType());
        self::assertSame(6, $mouvements[0]->getQuantity());
        self::assertSame(6, $mouvements[0]->getStockAfter());
        self::assertSame('Violoncelle', $mouvements[0]->getProductName());
        self::assertSame($produit->getId()->toRfc4122(), $mouvements[0]->getProduct()?->getId()->toRfc4122());
        self::assertSame(6, $produit->getStock(), 'Le stock du produit reste celui saisi.');
    }

    public function testUnProduitCreeSansStockNeProduitAucunMouvement(): void
    {
        self::bootKernel();

        ProductFactory::createOne(['stock' => 0]);

        self::assertSame([], $this->mouvements());
    }

    public function testLaModificationDUnProduitExistantNeCreePasDeNouveauMouvementInitial(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => 3]);
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $produit->setName('Renommé');
        $em->flush();

        self::assertCount(1, $this->mouvements());
    }

    public function testLeCompteConnecteDevientLAuteurDuMouvementInitial(): void
    {
        self::bootKernel();
        $admin = UserFactory::new()->admin()->create();
        self::getContainer()->get('security.token_storage')->setToken(
            new \Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken($admin, 'main', $admin->getRoles()),
        );

        ProductFactory::createOne(['stock' => 2]);

        $mouvements = $this->mouvements();
        self::assertCount(1, $mouvements);
        self::assertSame('admin@admin.com', $mouvements[0]->getAuthor()?->getEmail());
    }
}
