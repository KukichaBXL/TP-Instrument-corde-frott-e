<?php

declare(strict_types=1);

namespace App\Tests\ValueObject;

use App\ValueObject\PostalAddress;
use PHPUnit\Framework\TestCase;

final class PostalAddressTest extends TestCase
{
    public function testToLinesRespecteLOrdrePostalEtOmetLesLignesVides(): void
    {
        $adresse = new PostalAddress('Camille', 'Dupont', 'Quatuor des Marolles', '8, rue Haute', 'Bâtiment B', '1000', 'Bruxelles', 'BE', '+32 2 123 45 67');

        self::assertSame(
            ['Camille Dupont', 'Quatuor des Marolles', '8, rue Haute', 'Bâtiment B', '1000 Bruxelles', 'Belgique'],
            $adresse->toLines(),
            'Le téléphone ne fait pas partie des lignes postales.',
        );
    }

    public function testToLinesSansSocieteNiComplement(): void
    {
        $adresse = new PostalAddress('Camille', 'Dupont', null, '8, rue Haute', null, '1000', 'Bruxelles', 'BE', null);

        self::assertSame(['Camille Dupont', '8, rue Haute', '1000 Bruxelles', 'Belgique'], $adresse->toLines());
    }

    public function testLeNomDuPaysEstEnFrancais(): void
    {
        $suisse = new PostalAddress('A', 'B', null, 'rue', null, '1200', 'Genève', 'CH', null);

        self::assertSame('Suisse', $suisse->getCountryName());
    }

    public function testUnCodePaysInconnuEstRenduTelQuel(): void
    {
        $adresse = new PostalAddress('A', 'B', null, 'rue', null, '0000', 'Nulle part', 'ZZ', null);

        self::assertSame('ZZ', $adresse->getCountryName(), 'Un code inconnu ne doit ni lever d\'exception ni disparaître.');
        self::assertSame('ZZ', $adresse->toLines()[3]);
    }

    public function testLeNomCompletSansPrenomNAPasDEspaceEnTete(): void
    {
        $adresse = new PostalAddress('', 'Dupont', null, 'rue', null, '1000', 'Bruxelles', 'BE', null);

        self::assertSame('Dupont', $adresse->getFullName());
    }
}
