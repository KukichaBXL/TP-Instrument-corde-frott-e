<?php

declare(strict_types=1);

namespace App\Tests\Content;

use App\Content\PhotoCredits;
use App\Factory\ProductFactory;
use PHPUnit\Framework\TestCase;

final class PhotoCreditsTest extends TestCase
{
    private const RACINE = __DIR__.'/../..';

    private function credits(): PhotoCredits
    {
        return new PhotoCredits(self::RACINE.'/assets/images/credits.json');
    }

    public function testChaqueCreditEstCompletEtPointeVersUnFichierExistant(): void
    {
        foreach ($this->credits()->all() as $credit) {
            self::assertFileExists(self::RACINE.'/'.$credit->file);
            self::assertNotSame('', $credit->author);
            self::assertNotSame('', $credit->licence);
            self::assertStringStartsWith('https://', $credit->licenceUrl);
            self::assertStringStartsWith('https://', $credit->sourceUrl);
        }
    }

    public function testChaqueImageDeDecorADesCredits(): void
    {
        $fichiers = array_map(static fn ($c): string => $c->file, $this->credits()->all());

        foreach (glob(self::RACINE.'/assets/images/*.jpg') ?: [] as $chemin) {
            self::assertContains('assets/images/'.basename($chemin), $fichiers, basename($chemin).' n\'a pas de crédit.');
        }
    }

    public function testChaquePhotoDuCatalogueDeDemoADesCredits(): void
    {
        $fichiers = array_map(static fn ($c): string => $c->file, $this->credits()->all());

        foreach (ProductFactory::catalogue() as $fiche) {
            self::assertContains('fixtures/images/'.$fiche['image'], $fichiers, $fiche['image'].' n\'a pas de crédit.');
        }
    }

    public function testChaquePhotoNonGeneriqueDeFixturesADesCredits(): void
    {
        $fichiers = array_map(static fn ($c): string => $c->file, $this->credits()->all());
        $generiques = ['violon.jpg', 'alto.jpg', 'violoncelle.jpg', 'contrebasse.jpg', 'archet.jpg', 'accessoire.jpg'];

        foreach (glob(self::RACINE.'/fixtures/images/*.jpg') ?: [] as $chemin) {
            if (\in_array(basename($chemin), $generiques, true)) {
                continue;
            }
            self::assertContains('fixtures/images/'.basename($chemin), $fichiers, basename($chemin).' n\'a pas de crédit.');
        }
    }

    public function testChaqueCreditEstUniqueEtListeDansCreditsMd(): void
    {
        $fichiers = array_map(static fn ($c): string => $c->file, $this->credits()->all());
        self::assertSame($fichiers, array_values(array_unique($fichiers)), 'Un fichier ne doit être crédité qu\'une fois.');

        $markdown = (string) file_get_contents(self::RACINE.'/assets/images/CREDITS.md');
        foreach ($fichiers as $fichier) {
            self::assertStringContainsString(basename($fichier), $markdown, basename($fichier).' manque dans CREDITS.md.');
        }
    }

    public function testUnFichierIllisibleLeveUneException(): void
    {
        $this->expectException(\RuntimeException::class);

        @(new PhotoCredits(self::RACINE.'/inexistant.json'))->all();
    }
}
