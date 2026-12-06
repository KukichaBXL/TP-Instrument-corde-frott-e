<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Enum\InstrumentCategory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class HomeControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testLAccueilAffichePageEtMarque(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'L\'Âme & l\'Archet');
        self::assertSelectorTextContains('title', 'L\'Âme & l\'Archet');
        self::assertSelectorExists('.reassurance');
        self::assertSelectorExists('.testimonials');
    }

    public function testLAccueilNeMontreQueLaSelectionEnStock(): void
    {
        ProductFactory::createOne(['name' => 'Pièce choisie', 'featured' => true, 'stock' => 2, 'imageFilename' => 'violon.jpg']);
        ProductFactory::createOne(['name' => 'Pièce épuisée', 'featured' => true, 'stock' => 0, 'imageFilename' => 'violon.jpg']);
        ProductFactory::createOne(['name' => 'Pièce ordinaire', 'featured' => false, 'stock' => 5, 'imageFilename' => 'violon.jpg']);

        $crawler = $this->client->request('GET', '/');

        $noms = $crawler->filter('.card__title')->each(static fn ($n): string => trim($n->text()));
        self::assertSame(['Pièce choisie'], $noms);
    }

    public function testLaSectionSelectionEstAbsenteSansPieceMiseEnAvant(): void
    {
        ProductFactory::createOne(['featured' => false, 'imageFilename' => 'violon.jpg']);

        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#selection-title');
    }

    public function testLesSixUniversPointentVersLeCatalogue(): void
    {
        $crawler = $this->client->request('GET', '/');

        $liens = $crawler->filter('.universe__link');
        self::assertCount(6, $liens);
        foreach (InstrumentCategory::cases() as $categorie) {
            self::assertCount(1, $crawler->filter('.universe__link[href="/catalogue?category='.$categorie->value.'"]'));
        }
    }

    public function testLePiedDePageLieLesCreditsPhotographiques(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertCount(1, $crawler->filter('.site-footer a[href="/credits-photographiques"]'));
    }
}
