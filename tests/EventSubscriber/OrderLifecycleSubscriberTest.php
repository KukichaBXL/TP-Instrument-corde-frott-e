<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\Dto\Admin\RefundData;
use App\Dto\Admin\ShipmentData;
use App\Entity\Order;
use App\Entity\StockMovement;
use App\Enum\Carrier;
use App\Enum\OrderStatus;
use App\Enum\StockMovementType;
use App\Factory\UserFactory;
use App\Mailer\OrderMailer;
use App\Tests\Support\PaiementTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Effets des transitions `ship`, `cancel` et `refund` (ADR 0008, lot 4) : données du contexte, remise en stock, emails.
 */
final class OrderLifecycleSubscriberTest extends KernelTestCase
{
    use Factories;
    use PaiementTestTrait;
    use ResetDatabase;

    private WorkflowInterface $workflow;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->workflow = self::getContainer()->get('state_machine.order_process');
    }

    /**
     * Applique la transition puis envoie les emails programmés (ce que fait l'appelant après le commit).
     *
     * @param array<string, mixed> $contexte
     */
    private function appliquer(Order $commande, string $transition, array $contexte = []): void
    {
        $this->workflow->apply($commande, $transition, $contexte);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::getContainer()->get(OrderMailer::class)->sendScheduled();
    }

    /**
     * @return list<StockMovement>
     */
    private function remisesEnStock(Order $commande): array
    {
        return array_values(self::getContainer()->get(EntityManagerInterface::class)->getRepository(StockMovement::class)
            ->findBy(['relatedOrder' => $commande, 'type' => StockMovementType::RefundRestock]));
    }

    public function testExpedierSansDonneesDExpeditionLeveUneLogicExceptionEtLaisseLeStatut(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]], OrderStatus::Paid);

        try {
            $this->workflow->apply($commande, 'ship');
            self::fail('Expédier sans contexte `shipment` aurait dû lever une LogicException.');
        } catch (\LogicException) {
        }

        self::assertSame(OrderStatus::Paid, $commande->getStatus(), 'Le statut ne doit pas changer.');
        self::assertNull($commande->getShippingCarrier());
        self::assertNull($commande->getShippedAt());
        self::getContainer()->get(OrderMailer::class)->sendScheduled();
        self::assertEmailCount(0);
    }

    public function testExpedierAvecUnTransporteurNulEstRefuse(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]], OrderStatus::Paid);

        $this->expectException(\LogicException::class);
        $this->workflow->apply($commande, 'ship', ['shipment' => new ShipmentData(null, 'AB123')]);
    }

    public function testExpedierEnregistreLesDonneesEtProgrammeUnEmail(): void
    {
        $client = UserFactory::createOne();
        $commande = $this->creerCommande($client, [[$this->creerProduit(), 1]], OrderStatus::Paid);

        $this->appliquer($commande, 'ship', ['shipment' => new ShipmentData(Carrier::Ups, '1Z999')]);

        self::assertSame(OrderStatus::Shipped, $commande->getStatus());
        self::assertSame(Carrier::Ups, $commande->getShippingCarrier());
        self::assertSame('1Z999', $commande->getTrackingNumber());
        self::assertEmailCount(1);
        self::assertEmailHeaderSame(self::getMailerMessage(), 'to', $client->getEmail());
        self::assertEmailHeaderSame(self::getMailerMessage(), 'subject', 'Votre commande du '.$commande->getCreatedAt()->format('d/m/Y').' a été expédiée');
    }

    public function testAnnulerProgrammeUnEmailDAnnulation(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]]);

        $this->appliquer($commande, 'cancel');

        self::assertSame(OrderStatus::Cancelled, $commande->getStatus());
        self::assertEmailCount(1);
        self::assertEmailHeaderSame(self::getMailerMessage(), 'subject', 'Votre commande du '.$commande->getCreatedAt()->format('d/m/Y').' a été annulée');
    }

    public function testRembourserSansContexteLaisseLeMotifNulEtRemetEnStock(): void
    {
        $violon = $this->creerProduit('Violon A', 29900, 5);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2]], OrderStatus::Paid);
        self::assertSame(3, $violon->getStock(), 'Le paiement des fixtures décrémente le stock.');

        $this->appliquer($commande, 'refund');

        self::assertSame(OrderStatus::Refunded, $commande->getStatus());
        self::assertNull($commande->getRefundReason(), 'Sans contexte, le motif reste nul.');
        self::assertSame(5, $violon->getStock(), 'Sans données de remboursement, les articles sont remis en stock.');
        self::assertCount(1, $this->remisesEnStock($commande));
        self::assertEmailCount(1);
        self::assertEmailHeaderSame(self::getMailerMessage(), 'subject', 'Remboursement de votre commande du '.$commande->getCreatedAt()->format('d/m/Y'));
    }

    public function testRembourserEnregistreLeMotifDuContexte(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]], OrderStatus::Shipped);

        $this->appliquer($commande, 'refund', ['refund' => new RefundData('Article endommagé', true)]);

        self::assertSame('Article endommagé', $commande->getRefundReason());
        self::assertNotNull($commande->getRefundedAt());
    }

    public function testRembourserSansRemiseEnStockNeCreeAucunMouvementRefundRestock(): void
    {
        $violon = $this->creerProduit('Violon A', 29900, 5);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2]], OrderStatus::Paid);

        $this->appliquer($commande, 'refund', ['refund' => new RefundData('Article perdu', false)]);

        self::assertSame(OrderStatus::Refunded, $commande->getStatus());
        self::assertSame(3, $violon->getStock(), 'Le stock ne doit pas remonter.');
        self::assertSame([], $this->remisesEnStock($commande));
        // Le client est tout de même prévenu du remboursement.
        self::assertEmailCount(1);
    }

    public function testLeContexteFixturesSupprimeTousLesEmails(): void
    {
        $client = UserFactory::createOne();
        $expediee = $this->creerCommande($client, [[$this->creerProduit('A'), 1]], OrderStatus::Paid);
        $annulee = $this->creerCommande($client, [[$this->creerProduit('B'), 1]]);
        $remboursee = $this->creerCommande($client, [[$this->creerProduit('C'), 1]], OrderStatus::Paid);

        $this->appliquer($expediee, 'ship', ['fixtures' => true, 'shipment' => new ShipmentData(Carrier::Colissimo, 'DEMO1')]);
        $this->appliquer($annulee, 'cancel', ['fixtures' => true]);
        $this->appliquer($remboursee, 'refund', ['fixtures' => true]);

        // Aucun email ne doit partir avec le contexte « fixtures ».
        self::assertEmailCount(0);
        self::assertSame(OrderStatus::Shipped, $expediee->getStatus());
        self::assertSame(OrderStatus::Cancelled, $annulee->getStatus());
        self::assertSame(OrderStatus::Refunded, $remboursee->getStatus());
    }
}
