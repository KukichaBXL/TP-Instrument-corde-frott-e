<?php

declare(strict_types=1);

namespace App\Tests\Dto;

use App\Dto\Admin\OrderNoteData;
use App\Dto\Admin\RefundData;
use App\Dto\Admin\ShipmentData;
use App\Enum\Carrier;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Validation des DTO du back-office des commandes (ADR 0008, lot 4).
 */
final class AdminCommandeDtoTest extends KernelTestCase
{
    /**
     * @return list<string> chemins de propriété en violation
     */
    private function chemins(object $dto): array
    {
        self::bootKernel();
        $violations = self::getContainer()->get(ValidatorInterface::class)->validate($dto);

        return array_map(static fn ($v): string => $v->getPropertyPath(), iterator_to_array($violations));
    }

    public function testUneExpeditionAvecTransporteurEtSuiviEstValide(): void
    {
        self::assertSame([], $this->chemins(new ShipmentData(Carrier::Colissimo, '6A12345678')));
    }

    public function testLeTransporteurEstObligatoire(): void
    {
        self::assertContains('carrier', $this->chemins(new ShipmentData(null, 'AB123')));
    }

    public function testLeSuiviEstObligatoireSaufRemiseEnMainPropre(): void
    {
        foreach ([null, '', '   '] as $suivi) {
            self::assertContains('trackingNumber', $this->chemins(new ShipmentData(Carrier::Ups, $suivi)), 'Suivi manquant pour UPS.');
            self::assertSame([], $this->chemins(new ShipmentData(Carrier::HandDelivery, $suivi)), 'Pas de suivi exigé en main propre.');
        }
    }

    public function testLeSuiviEstLimiteACentCaracteres(): void
    {
        self::assertSame([], $this->chemins(new ShipmentData(Carrier::Fedex, str_repeat('A', 100))));
        self::assertContains('trackingNumber', $this->chemins(new ShipmentData(Carrier::Fedex, str_repeat('A', 101))));
    }

    public function testLeSuiviRefuseRetoursALaLigneEtCaracteresSpeciaux(): void
    {
        foreach (["AB\n123", "AB\r123", 'AB<script>', 'AB;123', 'AB%00', "AB\t1"] as $suivi) {
            self::assertContains('trackingNumber', $this->chemins(new ShipmentData(Carrier::Colissimo, $suivi)), 'Suivi invalide : '.json_encode($suivi));
        }
        self::assertSame([], $this->chemins(new ShipmentData(Carrier::Colissimo, 'AB 12.3-4/5')));
    }

    public function testLeMotifDeRemboursementRefuseLesRetoursALaLigne(): void
    {
        foreach (["a\nb", "a\rb", "a\r\nb"] as $motif) {
            self::assertContains('reason', $this->chemins(new RefundData($motif, true)));
        }
        self::assertSame([], $this->chemins(new RefundData('Colis perdu, client remboursé', true)));
    }

    public function testUnRemboursementRemetEnStockParDefaut(): void
    {
        $donnees = new RefundData();

        self::assertTrue($donnees->restock, 'La remise en stock est la valeur par défaut.');
        self::assertNull($donnees->reason);
        self::assertSame([], $this->chemins($donnees));
    }

    public function testLeMotifDeRemboursementEstLimiteA255Caracteres(): void
    {
        self::assertSame([], $this->chemins(new RefundData(str_repeat('a', 255), false)));
        self::assertContains('reason', $this->chemins(new RefundData(str_repeat('a', 256))));
    }

    public function testLaNoteInterneEstLimiteA5000Caracteres(): void
    {
        self::assertSame([], $this->chemins(new OrderNoteData(null)));
        self::assertSame([], $this->chemins(new OrderNoteData(str_repeat('a', 5000))));
        self::assertContains('note', $this->chemins(new OrderNoteData(str_repeat('a', 5001))));
    }
}
