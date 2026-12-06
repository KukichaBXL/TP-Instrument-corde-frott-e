<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Mode sombre : le cookie `theme` n'atteint le HTML que s'il figure dans la liste blanche. */
final class ThemeTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testSansCookieAucunAttributDataTheme(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertNull($crawler->filter('html')->attr('data-theme'), 'Sans cookie, <html> ne doit pas porter data-theme.');
    }

    public function testLeBoutonDeThemeEstRenduCacheParDefaut(): void
    {
        $crawler = $this->client->request('GET', '/');

        $boutons = $crawler->filter('button.theme-toggle[data-controller="theme"][data-action="theme#toggle"]');
        self::assertCount(1, $boutons, 'Le bouton de thème doit exister une seule fois.');
        self::assertNotNull($boutons->attr('hidden'), 'Le bouton doit porter l\'attribut hidden (affiché côté client).');
        self::assertSame('button', $boutons->attr('type'), 'Le bouton doit être de type button.');
        self::assertSame('Mode sombre', trim($boutons->text()), 'Le libellé doit être « Mode sombre ».');
    }

    #[DataProvider('themesValides')]
    public function testUnCookieValideEstReporteSurHtml(string $valeur): void
    {
        $this->client->getCookieJar()->set(new Cookie('theme', $valeur));

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSame($valeur, $crawler->filter('html')->attr('data-theme'), 'Le thème valide doit être posé sur <html>.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function themesValides(): iterable
    {
        yield 'sombre' => ['dark'];
        yield 'clair' => ['light'];
    }

    #[DataProvider('themesInvalides')]
    public function testUnCookieInvalideEstIgnoreSansEcho(string $valeur, bool $echoVerifiable): void
    {
        $this->client->getCookieJar()->set(new Cookie('theme', $valeur));

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertNull($crawler->filter('html')->attr('data-theme'), 'Une valeur hors liste blanche ne doit pas produire data-theme.');
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('data-theme=', $html, 'Aucun attribut data-theme ne doit apparaître dans la page.');
        // « sombre » / « DARK » figurent légitimement dans le texte de la page : l'écho n'est testé que pour les valeurs distinctives.
        if ($echoVerifiable) {
            self::assertStringNotContainsString($valeur, $html, 'La valeur du cookie ne doit jamais être répercutée dans la page.');
        }
        self::assertStringNotContainsString('onload="x', $html, 'Aucune injection d\'attribut ne doit passer.');
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function themesInvalides(): iterable
    {
        yield 'mot inconnu' => ['sombre', false];
        yield 'casse différente' => ['DARK', false];
        yield 'injection d\'attribut' => ['dark" onload="x', true];
        yield 'balise script' => ['<script>', true];
        yield 'chaîne vide' => ['', false];
    }
}
