<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\Carrier;
use App\Enum\OrderStatus;
use App\Tests\Support\AdresseTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Horodatages de statut, expédition, motif de remboursement et note interne (ADR 0008, lot 4).
 */
final class OrderCycleDeVieTest extends TestCase
{
    use AdresseTestTrait;

    private function commande(?OrderStatus $statut = null): Order
    {
        $commande = new Order(new User(), self::adresse());
        if (null !== $statut) {
            // Accès direct réservé aux tests unitaires de l'entité (hors workflow).
            $commande->setStatus($statut);
        }

        return $commande;
    }

    /**
     * @return iterable<string, array{OrderStatus, string}>
     */
    public static function statutsHorodates(): iterable
    {
        yield 'payée' => [OrderStatus::Paid, 'getPaidAt'];
        yield 'expédiée' => [OrderStatus::Shipped, 'getShippedAt'];
        yield 'annulée' => [OrderStatus::Cancelled, 'getCancelledAt'];
        yield 'remboursée' => [OrderStatus::Refunded, 'getRefundedAt'];
    }

    #[DataProvider('statutsHorodates')]
    public function testSetStatusPoseSeulementLHorodatageDuStatutAtteint(OrderStatus $statut, string $accesseur): void
    {
        $commande = $this->commande();
        foreach (['getPaidAt', 'getShippedAt', 'getCancelledAt', 'getRefundedAt'] as $autre) {
            self::assertNull($commande->$autre(), 'Aucun horodatage sur une commande neuve.');
        }

        $commande->setStatus($statut);

        self::assertInstanceOf(\DateTimeImmutable::class, $commande->$accesseur(), "L'horodatage du statut {$statut->value} doit être posé.");
        self::assertEquals($commande->getUpdatedAt(), $commande->$accesseur());
        foreach (array_diff(['getPaidAt', 'getShippedAt', 'getCancelledAt', 'getRefundedAt'], [$accesseur]) as $autre) {
            self::assertNull($commande->$autre(), "$autre ne doit pas être posé pour le statut {$statut->value}.");
        }
    }

    public function testLesStatutsSansHorodatageNEnPosentAucun(): void
    {
        foreach ([OrderStatus::PendingPayment, OrderStatus::Cart] as $statut) {
            $commande = $this->commande($statut);

            self::assertNull($commande->getPaidAt());
            self::assertNull($commande->getShippedAt());
            self::assertNull($commande->getCancelledAt());
            self::assertNull($commande->getRefundedAt());
            self::assertNotNull($commande->getUpdatedAt());
        }
    }

    public function testUnHorodatageDejaPoseEstConserveQuandLeStatutSuivantArrive(): void
    {
        $commande = $this->commande(OrderStatus::Paid);
        $payeeLe = $commande->getPaidAt();

        $commande->setStatus(OrderStatus::Shipped);

        self::assertSame($payeeLe, $commande->getPaidAt(), 'La date de paiement ne doit pas être écrasée.');
        self::assertNotNull($commande->getShippedAt());
    }

    public function testRecordShipmentEnregistreTransporteurEtSuiviRogne(): void
    {
        $commande = $this->commande(OrderStatus::Paid);

        $commande->recordShipment(Carrier::Chronopost, '  XY123  ');

        self::assertSame(Carrier::Chronopost, $commande->getShippingCarrier());
        self::assertSame('XY123', $commande->getTrackingNumber(), 'Le suivi doit être rogné.');
    }

    public function testRecordShipmentEnMainPropreAccepteUnSuiviAbsent(): void
    {
        $commande = $this->commande(OrderStatus::Paid);

        $commande->recordShipment(Carrier::HandDelivery, '   ');

        self::assertSame(Carrier::HandDelivery, $commande->getShippingCarrier());
        self::assertNull($commande->getTrackingNumber(), 'Un suivi vide doit devenir null.');
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsNonExpediables(): iterable
    {
        foreach ([OrderStatus::Cart, OrderStatus::PendingPayment, OrderStatus::Shipped, OrderStatus::Cancelled, OrderStatus::Refunded] as $statut) {
            yield $statut->value => [$statut];
        }
    }

    #[DataProvider('statutsNonExpediables')]
    public function testRecordShipmentRefuseHorsStatutPaye(OrderStatus $statut): void
    {
        $commande = $this->commande($statut);

        $this->expectException(\LogicException::class);
        $commande->recordShipment(Carrier::Colissimo, 'AB123');
    }

    public function testRecordShipmentRefuseUneSecondeExpedition(): void
    {
        $commande = $this->commande(OrderStatus::Paid);
        $commande->recordShipment(Carrier::Colissimo, 'AB123');

        try {
            $commande->recordShipment(Carrier::Ups, 'ZZ999');
            self::fail('Une seconde expédition aurait dû lever une LogicException.');
        } catch (\LogicException) {
        }

        self::assertSame(Carrier::Colissimo, $commande->getShippingCarrier(), 'Le premier enregistrement doit rester intact.');
        self::assertSame('AB123', $commande->getTrackingNumber());
    }

    public function testRecordShipmentRefuseUnSuiviManquantSaufMainPropre(): void
    {
        foreach ([null, '', '   '] as $suivi) {
            $commande = $this->commande(OrderStatus::Paid);
            try {
                $commande->recordShipment(Carrier::Colissimo, $suivi);
                self::fail('Le suivi est obligatoire pour Colissimo.');
            } catch (\LogicException) {
            }
            self::assertNull($commande->getShippingCarrier(), 'Rien ne doit être enregistré en cas de refus.');
        }
    }

    public function testRecordShipmentRefuseUnSuiviTropLongEtAccepteLaLimite(): void
    {
        $commande = $this->commande(OrderStatus::Paid);

        try {
            $commande->recordShipment(Carrier::Colissimo, str_repeat('A', 101));
            self::fail('Un suivi de 101 caractères doit être refusé.');
        } catch (\LogicException) {
        }
        self::assertNull($commande->getTrackingNumber());

        $commande->recordShipment(Carrier::Colissimo, str_repeat('A', 100));
        self::assertSame(100, mb_strlen((string) $commande->getTrackingNumber()), '100 caractères sont acceptés.');
    }

    public function testRecordShipmentRefuseUnSuiviAvecRetourALaLigneOuCaractereSpecial(): void
    {
        foreach (["AB\n123", "AB\r123", 'AB<b>', 'AB;1', "AB\t1"] as $suivi) {
            $commande = $this->commande(OrderStatus::Paid);
            try {
                $commande->recordShipment(Carrier::Colissimo, $suivi);
                self::fail('Suivi invalide accepté : '.json_encode($suivi));
            } catch (\LogicException) {
            }
            self::assertNull($commande->getTrackingNumber());
            self::assertNull($commande->getShippingCarrier());
        }
    }

    public function testRecordRefundReasonRefuseUnRetourALaLigne(): void
    {
        foreach (["a\nb", "a\rb"] as $motif) {
            $commande = $this->commande(OrderStatus::Paid);
            try {
                $commande->recordRefundReason($motif);
                self::fail('Motif avec retour à la ligne accepté.');
            } catch (\LogicException) {
            }
            self::assertNull($commande->getRefundReason());
        }
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsRembourses(): iterable
    {
        yield 'payée' => [OrderStatus::Paid];
        yield 'expédiée' => [OrderStatus::Shipped];
    }

    #[DataProvider('statutsRembourses')]
    public function testRecordRefundReasonEnregistreLeMotifRogne(OrderStatus $statut): void
    {
        $commande = $this->commande($statut);

        $commande->recordRefundReason('  Article endommagé  ');

        self::assertSame('Article endommagé', $commande->getRefundReason());
    }

    public function testRecordRefundReasonVideDonneNull(): void
    {
        foreach ([null, '', '  '] as $motif) {
            $commande = $this->commande(OrderStatus::Paid);
            $commande->recordRefundReason($motif);

            self::assertNull($commande->getRefundReason());
        }
    }

    public function testRecordRefundReasonRefuseUnStatutNonRemboursable(): void
    {
        foreach ([OrderStatus::Cart, OrderStatus::PendingPayment, OrderStatus::Cancelled, OrderStatus::Refunded] as $statut) {
            $commande = $this->commande($statut);
            try {
                $commande->recordRefundReason('Motif');
                self::fail("Le statut {$statut->value} n'est pas remboursable.");
            } catch (\LogicException) {
            }
            self::assertNull($commande->getRefundReason());
        }
    }

    public function testRecordRefundReasonRefuseUnDoublon(): void
    {
        $commande = $this->commande(OrderStatus::Paid);
        $commande->recordRefundReason('Premier motif');

        try {
            $commande->recordRefundReason('Second motif');
            self::fail('Un second motif aurait dû lever une LogicException.');
        } catch (\LogicException) {
        }

        self::assertSame('Premier motif', $commande->getRefundReason());
    }

    public function testRecordRefundReasonRefuseUnMotifDePlusDe255Caracteres(): void
    {
        $commande = $this->commande(OrderStatus::Paid);

        try {
            $commande->recordRefundReason(str_repeat('é', 256));
            self::fail('Un motif de 256 caractères doit être refusé.');
        } catch (\LogicException) {
        }
        self::assertNull($commande->getRefundReason());

        $commande->recordRefundReason(str_repeat('é', 255));
        self::assertSame(255, mb_strlen((string) $commande->getRefundReason()));
    }

    public function testSetInternalNoteRogneEtLeVideDevientNull(): void
    {
        $commande = $this->commande();

        $commande->setInternalNote("  Client à rappeler \n");
        self::assertSame('Client à rappeler', $commande->getInternalNote());

        foreach ([null, '', "  \n "] as $vide) {
            $commande->setInternalNote('Quelque chose');
            $commande->setInternalNote($vide);
            self::assertNull($commande->getInternalNote(), 'Une note vide doit effacer la note.');
        }
    }

    public function testSetInternalNoteAccepte5000CaracteresEtRefuseAuDela(): void
    {
        $commande = $this->commande();

        $commande->setInternalNote(str_repeat('é', 5000));
        self::assertSame(5000, mb_strlen((string) $commande->getInternalNote()));

        $this->expectException(\InvalidArgumentException::class);
        $commande->setInternalNote(str_repeat('é', 5001));
    }

    public function testUneNoteTropLongueLaisseLaNotePrecedenteIntacte(): void
    {
        $commande = $this->commande();
        $commande->setInternalNote('Ancienne note');

        try {
            $commande->setInternalNote(str_repeat('a', 5001));
            self::fail('Une note de 5001 caractères doit être refusée.');
        } catch (\InvalidArgumentException) {
        }

        self::assertSame('Ancienne note', $commande->getInternalNote());
    }
}
