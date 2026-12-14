<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Garde-fou ADR 0008 : le stock d'un produit ne varie que par App\Service\Stock\StockManager,
 * qui journalise chaque mouvement.
 */
final class StockModifieSeulementParStockManagerTest extends TestCase
{
    public function testLesMutateursDeStockNeSontAppelesQueParStockManager(): void
    {
        $racine = \dirname(__DIR__, 2);
        $fautifs = [];

        foreach ((new Finder())->files()->in($racine.'/src')->name('*.php') as $fichier) {
            $chemin = str_replace('\\', '/', $fichier->getRelativePathname());
            if (\in_array($chemin, ['Entity/Product.php', 'Service/Stock/StockManager.php'], true)) {
                continue;
            }
            if (1 === preg_match('/->(decreaseStock|increaseStock|setStock)\(/', $fichier->getContents())) {
                $fautifs[] = $chemin;
            }
        }

        self::assertSame([], $fautifs, 'Le stock ne doit être modifié que par StockManager : appel d\'un mutateur trouvé dans ces fichiers.');
    }

    public function testStockManagerEstLaSeuleClasseAAppelerLesMutateursDecrementEtIncrement(): void
    {
        $contenu = (string) file_get_contents(\dirname(__DIR__, 2).'/src/Service/Stock/StockManager.php');

        self::assertStringContainsString('->decreaseStock(', $contenu, 'StockManager doit porter la décrémentation.');
        self::assertStringContainsString('->increaseStock(', $contenu, 'StockManager doit porter l\'incrémentation.');
    }
}
