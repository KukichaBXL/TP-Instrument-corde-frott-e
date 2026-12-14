<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\Admin\RefundData;
use App\Dto\Admin\ShipmentData;
use App\Entity\Order;
use App\Entity\StockMovement;
use App\Enum\Carrier;
use App\Enum\OrderEmail;
use App\Enum\OrderStatus;
use App\Enum\StockMovementType;
use App\Factory\UserFactory;
use App\Mailer\OrderMailer;
use App\Service\AdminOrderTransitioner;
use App\Tests\Support\PaiementTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AdminOrderTransitionerTest extends KernelTestCase
{
    use Factories;
    use PaiementTestTrait;
    use ResetDatabase;

    private AdminOrderTransitioner $transitioner;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->transitioner = self::getContainer()->get(AdminOrderTransitioner::class);
    }

    private function appliquer(Order $commande, string $transition): bool
    {
        return match ($transition) {
            'ship' => $this->transitioner->ship($commande, new ShipmentData(Carrier::Colissimo, '6A12345678')),
            'cancel' => $this->transitioner->cancel($commande),
            default => $this->transitioner->refund($commande, new RefundData('Test', true)),
        };
    }

    /**
     * @return iterable<string, array{OrderStatus, string, OrderStatus}>
     */
    public static function transitionsValides(): iterable
    {
        yield 'expédier une commande payée' => [OrderStatus::Paid, 'ship', OrderStatus::Shipped];
        yield 'annuler une commande en attente' => [OrderStatus::PendingPayment, 'cancel', OrderStatus::Cancelled];
        yield 'rembourser une commande payée' => [OrderStatus::Paid, 'refund', OrderStatus::Refunded];
        yield 'rembourser une commande expédiée' => [OrderStatus::Shipped, 'refund', OrderStatus::Refunded];
    }

    #[DataProvider('transitionsValides')]
    public function testTransitionValideChangeLeStatut(OrderStatus $depart, string $transition, OrderStatus $attendu): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit('Violon A', 29900, 5), 2]], $depart);
        // Relecture : l identity map a été vidée, la commande doit être gérée à nouveau.
        $commande = $this->em()->find(Order::class, $commande->getId());

        self::assertTrue($this->appliquer($commande, $transition), 'La transition possible doit être appliquée.');
        self::assertSame($attendu, $this->statutEnBase($commande->getId()));
    }

    public function testTransitionImpossibleRenvoieFalseEtLaisseLeStatut(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]], OrderStatus::PendingPayment);

        self::assertFalse($this->appliquer($commande, 'ship'), 'Expédier une commande non payée est impossible.');
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()));
    }

    public function testTransitionImpossibleSurCommandeAnnulee(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]], OrderStatus::Cancelled);

        self::assertFalse($this->appliquer($commande, 'refund'));
        self::assertSame(OrderStatus::Cancelled, $this->statutEnBase($commande->getId()));
    }

    public function testExpedierEnregistreTransporteurEtSuivi(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]], OrderStatus::Paid);
        $commande = $this->em()->find(Order::class, $commande->getId());

        self::assertTrue($this->transitioner->ship($commande, new ShipmentData(Carrier::Chronopost, 'CH987654')));

        $enBase = $this->em()->find(Order::class, $commande->getId());
        self::assertSame(Carrier::Chronopost, $enBase->getShippingCarrier());
        self::assertSame('CH987654', $enBase->getTrackingNumber());
        self::assertNotNull($enBase->getShippedAt());
        self::assertEmailCount(1);
        self::assertEmailHeaderSame(self::getMailerMessage(), 'to', $enBase->getCustomer()->getEmail());
    }

    public function testRembourserAvecRemiseEnStockCreeLesMouvementsEtRemonteLeStock(): void
    {
        $violon = $this->creerProduit('Violon A', 29900, 5);
        $archet = $this->creerProduit('Archet B', 1999, 10);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2], [$archet, 3]], OrderStatus::Paid);
        $commande = $this->em()->find(Order::class, $commande->getId());

        self::assertTrue($this->transitioner->refund($commande, new RefundData('Retour client', true)));

        self::assertSame(5, $this->stockEnBase($violon->getId()), 'Stock du violon remonté (5 - 2 + 2).');
        self::assertSame(10, $this->stockEnBase($archet->getId()), 'Stock de l\'archet remonté (10 - 3 + 3).');
        $mouvements = $this->em()->getRepository(StockMovement::class)->findBy(['type' => StockMovementType::RefundRestock]);
        self::assertCount(2, $mouvements);
        self::assertSame(5, array_sum(array_map(static fn (StockMovement $m): int => $m->getQuantity(), $mouvements)));
        self::assertSame('Retour client', $this->em()->find(Order::class, $commande->getId())->getRefundReason());

        // Cohérence du journal : le stock courant égale la somme des mouvements de chaque produit.
        foreach ([$violon, $archet] as $produit) {
            $somme = array_sum(array_map(
                static fn (StockMovement $m): int => $m->getQuantity(),
                $this->em()->getRepository(StockMovement::class)->findBy(['product' => $produit->getId()]),
            ));
            self::assertSame($this->stockEnBase($produit->getId()), $somme, 'Stock = somme des mouvements pour '.$produit->getName());
        }
    }

    public function testRembourserUneCommandeDontUnProduitAEteSupprimeNeProvoquePasDErreur(): void
    {
        $violon = $this->creerProduit('Violon A', 29900, 5);
        $archet = $this->creerProduit('Archet B', 1999, 10);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2], [$archet, 3]], OrderStatus::Paid);
        $idCommande = $commande->getId();
        $idViolon = $violon->getId();
        $idArchet = $archet->getId();

        // La commande est chargée (produits en mémoire), puis le violon est supprimé en base par ailleurs.
        $commande = $this->em()->find(Order::class, $idCommande);
        foreach ($commande->getItems() as $ligne) {
            $ligne->getProduct();
        }
        self::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class)->getConnection()->executeStatement('DELETE FROM product WHERE id = ?', [$idViolon->toBinary()]);

        self::assertTrue($this->transitioner->refund($commande, new RefundData('Retour', true)));

        self::assertSame(OrderStatus::Refunded, $this->statutEnBase($idCommande));
        self::assertSame(10, $this->stockEnBase($idArchet), 'Le produit restant est remis en stock (10 - 3 + 3).');
        $mouvements = $this->em()->getRepository(StockMovement::class)->findBy(['type' => StockMovementType::RefundRestock]);
        self::assertCount(1, $mouvements, 'Aucun mouvement pour la ligne dont le produit a disparu.');
        $somme = array_sum(array_map(
            static fn (StockMovement $m): int => $m->getQuantity(),
            $this->em()->getRepository(StockMovement::class)->findBy(['product' => $idArchet]),
        ));
        self::assertSame($this->stockEnBase($idArchet), $somme, 'Stock = somme des mouvements.');
    }

    public function testRembourserSansRemiseEnStockLaisseLeStockInchange(): void
    {
        $violon = $this->creerProduit('Violon A', 29900, 5);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2]], OrderStatus::Shipped);
        $stockAvant = $this->stockEnBase($violon->getId());
        $commande = $this->em()->find(Order::class, $commande->getId());

        self::assertTrue($this->transitioner->refund($commande, new RefundData(null, false)));

        self::assertSame(OrderStatus::Refunded, $this->statutEnBase($commande->getId()));
        self::assertSame($stockAvant, $this->stockEnBase($violon->getId()));
        self::assertSame([], $this->em()->getRepository(StockMovement::class)->findBy(['type' => StockMovementType::RefundRestock]));
    }

    public function testLEmailPartApresLeCommitSeulement(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]], OrderStatus::PendingPayment);
        $commande = $this->em()->find(Order::class, $commande->getId());
        $statutVuALEnvoi = null;

        // Observe la base au moment de l'envoi : la commande doit déjà être annulée (donc commitée).
        $dispatcher = self::getContainer()->get('event_dispatcher');
        $dispatcher->addListener(\Symfony\Component\Mailer\Event\MessageEvent::class, static function () use ($commande, &$statutVuALEnvoi): void {
            $statutVuALEnvoi = self::getContainer()->get('doctrine.dbal.default_connection')
                ->fetchOne('SELECT status FROM `order` WHERE id = ?', [$commande->getId()->toBinary()]);
        });

        self::assertTrue($this->transitioner->cancel($commande));

        self::assertSame('cancelled', $statutVuALEnvoi, 'L\'email doit être envoyé après le commit.');
        self::assertEmailCount(1);
    }

    public function testTransitionImpossibleNEnvoieAucunEmail(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]], OrderStatus::Cancelled);

        self::assertFalse($this->transitioner->cancel($commande));
        self::assertFalse($this->transitioner->ship($commande, new ShipmentData(Carrier::Ups, 'X1')));
        self::assertFalse($this->transitioner->refund($commande, new RefundData()));

        self::assertEmailCount(0);
    }

    public function testUneExceptionJetteLesEmailsProgrammesEtLaisseLeStatut(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]], OrderStatus::Paid);
        $commande = $this->em()->find(Order::class, $commande->getId());
        $mailer = self::getContainer()->get(OrderMailer::class);
        // Un email résiduel programmé avant l'échec ne doit pas partir.
        $mailer->schedule($commande, OrderEmail::Shipped);

        try {
            $this->transitioner->ship($commande, new ShipmentData(null, 'AB123'));
            self::fail('Des données d\'expédition sans transporteur doivent lever une exception.');
        } catch (\LogicException) {
        }
        $mailer->sendScheduled();

        // Les emails programmés doivent être jetés après une exception.
        self::assertEmailCount(0);
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande->getId()));
    }
}
