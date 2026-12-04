<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Factory\ProductFactory;
use App\Tests\Support\PanierTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CartCounterComponentTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use PanierTestTrait;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testLeCompteurAfficheZeroPourUnPanierVide(): void
    {
        $rendu = (string) $this->createLiveComponent('CartCounterComponent', [], $this->client)->render();

        self::assertStringContainsString('Panier (0)', $rendu);
    }

    public function testLeCompteurAdditionneLesQuantites(): void
    {
        $a = ProductFactory::createOne(['stock' => 10]);
        $b = ProductFactory::createOne(['stock' => 10]);
        $this->remplirPanier($this->client, [[$a, 2], [$b, 3]]);

        $rendu = (string) $this->createLiveComponent('CartCounterComponent', [], $this->client)->render();

        self::assertStringContainsString('Panier (5)', $rendu, 'Le compteur doit afficher la somme des quantités.');
    }

    public function testLEvenementCartUpdatedActualiseLeCompteur(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $composant = $this->createLiveComponent('CartCounterComponent', [], $this->client);
        self::assertStringContainsString('Panier (0)', (string) $composant->render());

        $this->remplirPanier($this->client, [[$produit, 4]]);
        $composant->emit('cart:updated');

        self::assertStringContainsString('Panier (4)', (string) $composant->render(), 'Le re-rendu doit refléter le nouveau panier.');
    }
}
