<?php

declare(strict_types=1);

namespace App\Tests\Workflow;

use App\Dto\Admin\ShipmentData;
use App\Entity\Order;
use App\Entity\User;
use App\Enum\Carrier;
use App\Enum\OrderStatus;
use App\Tests\Support\AdresseTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\WorkflowInterface;

final class OrderProcessTest extends KernelTestCase
{
    use AdresseTestTrait;

    /** Chemin de transitions menant à chaque statut depuis une commande neuve. */
    private const array CHEMINS = [
        'cart' => [],
        'pending_payment' => ['checkout'],
        'paid' => ['checkout', 'pay'],
        'shipped' => ['checkout', 'pay', 'ship'],
        'cancelled' => ['checkout', 'cancel'],
        'refunded' => ['checkout', 'pay', 'refund'],
    ];

    private WorkflowInterface $workflow;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->workflow = self::getContainer()->get('state_machine.order_process');
    }

    private function commandeAuStatut(string $statut): Order
    {
        $commande = new Order(new User(), self::adresse());
        foreach (self::CHEMINS[$statut] as $transition) {
            // `ship` exige ses données d'expédition (ADR 0008) ; les autres transitions ignorent le contexte.
            $this->workflow->apply($commande, $transition, ['shipment' => new ShipmentData(Carrier::Colissimo, '6A12345678')]);
        }

        return $commande;
    }

    public function testLesPlacesCorrespondentAuxValeursDeOrderStatus(): void
    {
        $places = array_keys($this->workflow->getDefinition()->getPlaces());
        $valeurs = array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases());

        self::assertEqualsCanonicalizing($valeurs, $places, 'Les places du workflow doivent être exactement les valeurs de OrderStatus.');
    }

    public function testUneCommandeNeuveEstAuStatutPanier(): void
    {
        $commande = new Order(new User(), self::adresse());

        self::assertSame(OrderStatus::Cart, $commande->getStatus());
        self::assertSame(['cart' => 1], $this->workflow->getMarking($commande)->getPlaces());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function transitionsAutorisees(): iterable
    {
        yield 'checkout depuis cart' => ['cart', 'checkout'];
        yield 'pay depuis pending_payment' => ['pending_payment', 'pay'];
        yield 'ship depuis paid' => ['paid', 'ship'];
        yield 'cancel depuis cart' => ['cart', 'cancel'];
        yield 'cancel depuis pending_payment' => ['pending_payment', 'cancel'];
        yield 'refund depuis paid' => ['paid', 'refund'];
        yield 'refund depuis shipped' => ['shipped', 'refund'];
    }

    #[DataProvider('transitionsAutorisees')]
    public function testTransitionAutorisee(string $depuis, string $transition): void
    {
        $commande = $this->commandeAuStatut($depuis);

        self::assertTrue($this->workflow->can($commande, $transition), "La transition « $transition » doit être possible depuis « $depuis ».");
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function transitionsInterdites(): iterable
    {
        yield 'pay depuis cart' => ['cart', 'pay'];
        yield 'ship depuis cart' => ['cart', 'ship'];
        yield 'ship depuis pending_payment' => ['pending_payment', 'ship'];
        yield 'cancel depuis paid' => ['paid', 'cancel'];
        yield 'cancel depuis shipped' => ['shipped', 'cancel'];
        yield 'refund depuis pending_payment' => ['pending_payment', 'refund'];
        yield 'refund depuis cart' => ['cart', 'refund'];
        yield 'checkout depuis paid' => ['paid', 'checkout'];
        foreach (['checkout', 'pay', 'ship', 'cancel', 'refund'] as $transition) {
            yield "$transition depuis cancelled" => ['cancelled', $transition];
            yield "$transition depuis refunded" => ['refunded', $transition];
        }
    }

    #[DataProvider('transitionsInterdites')]
    public function testTransitionInterdite(string $depuis, string $transition): void
    {
        $commande = $this->commandeAuStatut($depuis);

        self::assertFalse($this->workflow->can($commande, $transition), "La transition « $transition » doit être refusée depuis « $depuis ».");

        $this->expectException(NotEnabledTransitionException::class);
        $this->workflow->apply($commande, $transition);
    }

    public function testUneTransitionRefuseeLaisseLeStatutInchange(): void
    {
        $commande = $this->commandeAuStatut('cart');

        try {
            $this->workflow->apply($commande, 'pay');
            self::fail('La transition pay depuis cart aurait dû lever une exception.');
        } catch (NotEnabledTransitionException) {
        }

        self::assertSame(OrderStatus::Cart, $commande->getStatus(), 'Le statut ne doit pas changer après un refus.');
    }

    public function testApresApplyLeStatutEstUneEnumEtUpdatedAtEstRenseigne(): void
    {
        $commande = new Order(new User(), self::adresse());
        self::assertNull($commande->getUpdatedAt());

        $this->workflow->apply($commande, 'checkout');

        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus(), "getStatus() doit renvoyer l'enum, pas une chaîne.");
        self::assertInstanceOf(\DateTimeImmutable::class, $commande->getUpdatedAt(), 'updatedAt doit être renseigné après une transition.');
    }

    public function testLeCheminCompletJusquAExpedie(): void
    {
        $commande = $this->commandeAuStatut('shipped');

        self::assertSame(OrderStatus::Shipped, $commande->getStatus());
        self::assertSame(Carrier::Colissimo, $commande->getShippingCarrier(), 'Le transporteur du contexte doit être enregistré.');
        self::assertSame('6A12345678', $commande->getTrackingNumber());
    }

    public function testExpedierSansDonneesDExpeditionEstRefuse(): void
    {
        $commande = $this->commandeAuStatut('paid');

        try {
            $this->workflow->apply($commande, 'ship');
            self::fail('Expédier sans contexte `shipment` aurait dû lever une LogicException.');
        } catch (\LogicException) {
        }

        self::assertSame(OrderStatus::Paid, $commande->getStatus(), 'Le statut ne doit pas changer.');
        self::assertNull($commande->getShippingCarrier());
    }
}
