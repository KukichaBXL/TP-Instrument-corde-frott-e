<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

final class MarkAsDefaultTest extends TestCase
{
    /** Seuls fichiers autorisés à appeler `markAsDefault()` (définition comprise). */
    private const array AUTORISES = [
        'Entity/Address.php',
        'Service/AddressBook.php',
        'Factory/AddressFactory.php',
    ];

    public function testMarkAsDefaultNEstAppeleQueParAddressBookEtAddressFactory(): void
    {
        $racine = \dirname(__DIR__, 2);
        $fautifs = [];

        foreach ((new Finder())->files()->in($racine.'/src')->name('*.php') as $fichier) {
            if (\in_array(str_replace('\\', '/', $fichier->getRelativePathname()), self::AUTORISES, true)) {
                continue;
            }
            if (str_contains($fichier->getContents(), 'markAsDefault(')) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }

        self::assertSame([], $fautifs, "L'adresse par défaut ne se modifie que par AddressBook (unicité) : appel de markAsDefault( trouvé dans ces fichiers.");
    }

    public function testLesTemplatesNAppellentPasMarkAsDefault(): void
    {
        $racine = \dirname(__DIR__, 2);
        $fautifs = [];

        foreach ((new Finder())->files()->in($racine.'/templates')->name('*.twig') as $fichier) {
            if (str_contains($fichier->getContents(), 'markAsDefault')) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }

        self::assertSame([], $fautifs);
    }
}
