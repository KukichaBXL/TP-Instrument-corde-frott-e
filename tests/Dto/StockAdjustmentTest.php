<?php

declare(strict_types=1);

namespace App\Tests\Dto;

use App\Dto\Admin\StockAdjustment;
use App\Enum\StockAdjustmentReason;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class StockAdjustmentTest extends KernelTestCase
{
    /**
     * @return list<string> chemins de propriété en violation
     */
    private function chemins(StockAdjustment $dto): array
    {
        self::bootKernel();
        $violations = self::getContainer()->get(ValidatorInterface::class)->validate($dto);

        return array_map(static fn ($v): string => $v->getPropertyPath(), iterator_to_array($violations));
    }

    public function testUnAjustementValideNaAucuneViolation(): void
    {
        self::assertSame([], $this->chemins(new StockAdjustment(5, StockAdjustmentReason::Reception)));
        self::assertSame([], $this->chemins(new StockAdjustment(-3, StockAdjustmentReason::Damage, 'Casse')));
    }

    public function testUneVariationNulleEstRefusee(): void
    {
        self::assertContains('delta', $this->chemins(new StockAdjustment(0, StockAdjustmentReason::Inventory)));
    }

    public function testUneVariationHorsBornesEstRefusee(): void
    {
        self::assertContains('delta', $this->chemins(new StockAdjustment(100001, StockAdjustmentReason::Reception)));
        self::assertContains('delta', $this->chemins(new StockAdjustment(-100001, StockAdjustmentReason::Inventory)));
        self::assertSame([], $this->chemins(new StockAdjustment(100000, StockAdjustmentReason::Reception)), 'La borne 100000 est acceptée.');
    }

    public function testLeMotifEstObligatoire(): void
    {
        self::assertContains('reason', $this->chemins(new StockAdjustment(1, null)));
    }

    public function testLeMotifAutreExigeUnCommentaire(): void
    {
        self::assertContains('comment', $this->chemins(new StockAdjustment(1, StockAdjustmentReason::Other)));
        self::assertContains('comment', $this->chemins(new StockAdjustment(1, StockAdjustmentReason::Other, "  \t ")), 'Un commentaire fait d\'espaces ne compte pas.');
        self::assertSame([], $this->chemins(new StockAdjustment(1, StockAdjustmentReason::Other, 'Prêt à un confrère')));
    }

    public function testLesAutresMotifsNExigentPasDeCommentaire(): void
    {
        foreach ([StockAdjustmentReason::Reception, StockAdjustmentReason::Inventory, StockAdjustmentReason::Damage, StockAdjustmentReason::CustomerReturn] as $motif) {
            self::assertSame([], $this->chemins(new StockAdjustment(1, $motif)), 'Motif '.$motif->value.' sans commentaire.');
        }
    }

    public function testLeCommentaireEstLimiteA255Caracteres(): void
    {
        self::assertContains('comment', $this->chemins(new StockAdjustment(1, StockAdjustmentReason::Damage, str_repeat('a', 256))));
        self::assertSame([], $this->chemins(new StockAdjustment(1, StockAdjustmentReason::Damage, str_repeat('a', 255))));
    }
}
