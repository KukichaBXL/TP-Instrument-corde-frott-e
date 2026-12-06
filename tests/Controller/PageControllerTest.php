<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Content\PhotoCredits;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PageControllerTest extends WebTestCase
{
    #[DataProvider('pages')]
    public function testLesPagesEditorialesRepondent(string $url, string $titre): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $titre);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pages(): iterable
    {
        yield 'La Maison' => ['/la-maison', 'L\'art de faire chanter le bois'];
        yield 'Services' => ['/services', 'Un instrument suivi toute sa vie'];
        yield 'Crédits' => ['/credits-photographiques', 'Crédits photographiques'];
    }

    public function testChaqueCreditEstAfficheAvecAuteurLicenceEtSource(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/credits-photographiques');

        $credits = self::getContainer()->get(PhotoCredits::class)->all();
        self::assertNotEmpty($credits);
        self::assertCount(\count($credits), $crawler->filter('.credits tbody tr'));

        $texte = $crawler->filter('.credits')->text();
        foreach ($credits as $credit) {
            self::assertStringContainsString($credit->author, $texte);
            self::assertStringContainsString($credit->licence, $texte);
            self::assertGreaterThan(0, $crawler->filter('.credits a[href="'.$credit->sourceUrl.'"]')->count(), 'Lien source manquant : '.$credit->sourceUrl);
        }
    }
}
