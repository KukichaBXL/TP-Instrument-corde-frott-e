<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

final class NoDirectSetStatusTest extends TestCase
{
    public function testAucunAppelDirectASetStatusHorsDeLEntiteOrder(): void
    {
        $racine = \dirname(__DIR__, 2);
        $fautifs = [];

        foreach ((new Finder())->files()->in($racine.'/src')->name('*.php') as $fichier) {
            if ('Entity/Order.php' === str_replace('\\', '/', $fichier->getRelativePathname())) {
                continue;
            }
            if (str_contains($fichier->getContents(), '->setStatus(')) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }

        self::assertSame([], $fautifs, 'Le statut ne doit changer que par le workflow : appel de ->setStatus( trouvé dans ces fichiers.');
    }
}
