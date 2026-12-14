<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\Carrier;
use PHPUnit\Framework\TestCase;

final class CarrierTest extends TestCase
{
    public function testSeuleLaRemiseEnMainPropreDispenseDuNumeroDeSuivi(): void
    {
        foreach (Carrier::cases() as $transporteur) {
            self::assertSame(Carrier::HandDelivery !== $transporteur, $transporteur->requiresTrackingNumber(), $transporteur->value);
        }
    }

    public function testChaqueTransporteurAUnLibelleFrancaisNonVideEtUnique(): void
    {
        $libelles = array_map(static fn (Carrier $c): string => $c->label(), Carrier::cases());

        foreach ($libelles as $libelle) {
            self::assertNotSame('', trim($libelle));
        }
        self::assertCount(\count($libelles), array_unique($libelles), 'Les libellés doivent être distincts.');
        self::assertSame('Remise en main propre', Carrier::HandDelivery->label());
        self::assertSame('DHL Express', Carrier::DhlExpress->label());
    }
}
