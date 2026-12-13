<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\Entity\StockMovement;
use App\Enum\StockMovementType;
use App\Factory\UserFactory;
use App\Tests\Support\PaiementTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Paiement -> mouvements « sale » (ADR 0008 §1) : un par ligne, stock = somme des mouvements.
 */
final class OrderPaidSubscriberMouvementsTest extends KernelTestCase
{
    use Factories;
    use PaiementTestTrait;
    use ResetDatabase;

    public function testLePaiementCreeUnMouvementSaleParLigneRattacheALaCommande(): void
    {
        self::bootKernel();
        $violon = $this->creerProduit('Violon', 29900, 5);
        $alto = $this->creerProduit('Alto', 39900, 4);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2], [$alto, 1]]);

        self::getContainer()->get('state_machine.order_process')->apply($commande, 'pay', ['fixtures' => true]);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $ventes = $this->em()->getRepository(StockMovement::class)->findBy(['type' => StockMovementType::Sale]);
        self::assertCount(2, $ventes, 'Un mouvement de vente par ligne de commande.');
        $parNom = [];
        foreach ($ventes as $vente) {
            $parNom[$vente->getProductName()] = $vente;
            self::assertSame($commande->getId()->toRfc4122(), $vente->getRelatedOrder()?->getId()->toRfc4122());
        }
        self::assertSame(-2, $parNom['Violon']->getQuantity());
        self::assertSame(3, $parNom['Violon']->getStockAfter());
        self::assertSame(-1, $parNom['Alto']->getQuantity());
        self::assertSame(3, $parNom['Alto']->getStockAfter());
    }

    public function testApresPaiementLeStockEstLaSommeDesMouvements(): void
    {
        self::bootKernel();
        $violon = $this->creerProduit('Violon', 29900, 5);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 3]]);

        self::getContainer()->get('state_machine.order_process')->apply($commande, 'pay', ['fixtures' => true]);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $mouvements = $this->em()->getRepository(StockMovement::class)->findBy(['product' => $violon->getId()]);
        self::assertSame($this->stockEnBase($violon->getId()), array_sum(array_map(static fn (StockMovement $m): int => $m->getQuantity(), $mouvements)));
        self::assertSame(2, $this->stockEnBase($violon->getId()));
    }

    public function testUneCommandeNonPayeeNeCreeAucuneVente(): void
    {
        self::bootKernel();
        $violon = $this->creerProduit('Violon', 29900, 5);
        $this->creerCommande(UserFactory::createOne(), [[$violon, 3]]);

        self::assertSame([], $this->em()->getRepository(StockMovement::class)->findBy(['type' => StockMovementType::Sale]));
        self::assertSame(5, $this->stockEnBase($violon->getId()));
    }
}
