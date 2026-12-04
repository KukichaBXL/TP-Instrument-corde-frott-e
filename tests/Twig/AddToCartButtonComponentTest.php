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

final class AddToCartButtonComponentTest extends WebTestCase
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

    public function testAjouterUneQuantiteMetLeProduitDansLePanier(): void
    {
        $produit = ProductFactory::createOne(['stock' => 8]);

        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client);
        $composant->set('quantity', 3)->call('add');

        self::assertSame([$produit->getId()->toRfc4122() => 3], $this->lirePanier($this->client), 'Trois exemplaires doivent être au panier.');
        self::assertStringContainsString('Ajouté au panier', (string) $composant->render());
        self::assertNotNull($composant->getEmittedEvent($composant->render(), 'cart:updated'), 'L\'événement cart:updated doit être émis.');
    }

    public function testLesAjoutsSeCumulent(): void
    {
        $produit = ProductFactory::createOne(['stock' => 8]);

        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client);
        $composant->set('quantity', 2)->call('add');
        $composant->set('quantity', 3)->call('add');

        self::assertSame([$produit->getId()->toRfc4122() => 5], $this->lirePanier($this->client), '2 + 3 = 5 exemplaires.');
    }

    public function testLaQuantiteEstPlafonneeAuStockAvecMessage(): void
    {
        $produit = ProductFactory::createOne(['stock' => 4]);

        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client);
        $composant->set('quantity', 10)->call('add');

        self::assertSame([$produit->getId()->toRfc4122() => 4], $this->lirePanier($this->client), 'La quantité est plafonnée au stock.');
        self::assertStringContainsString('Quantité limitée au stock disponible', (string) $composant->render());
    }

    public function testLaQuantiteEstPlafonneeADixAvecUnGrosStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 100]);

        $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client)
            ->set('quantity', 999)->call('add');

        self::assertSame([$produit->getId()->toRfc4122() => 10], $this->lirePanier($this->client), 'Le plafond par ligne est de 10.');
    }

    public function testUneQuantiteNegativeOuNulleDevientUn(): void
    {
        $produit = ProductFactory::createOne(['stock' => 8]);

        $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client)
            ->set('quantity', -5)->call('add');

        self::assertSame([$produit->getId()->toRfc4122() => 1], $this->lirePanier($this->client), 'Une quantité négative devient 1.');
    }

    public function testUnProduitEnRuptureNEstPasAjoute(): void
    {
        $produit = ProductFactory::createOne(['stock' => 0]);

        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client);
        $composant->call('add');

        self::assertSame([], $this->lirePanier($this->client), 'Un produit en rupture ne doit pas entrer au panier.');
        self::assertStringContainsString('Produit indisponible', (string) $composant->render());
    }

    public function testLeRenduProposeUneQuantiteMaximaleBornee(): void
    {
        $produit = ProductFactory::createOne(['stock' => 4]);
        $gros = ProductFactory::createOne(['stock' => 40]);

        $petit = (string) $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client)->render();
        $grand = (string) $this->createLiveComponent('AddToCartButtonComponent', ['product' => $gros], $this->client)->render();

        self::assertStringContainsString('max="4"', $petit, 'Le maximum suit le stock quand il est inférieur à 10.');
        self::assertStringContainsString('max="10"', $grand, 'Le maximum ne dépasse jamais 10.');
    }

    public function testLeBoutonEstDesactiveEnRupture(): void
    {
        $produit = ProductFactory::createOne(['stock' => 0]);

        $rendu = (string) $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $this->client)->render();

        self::assertStringContainsString('Indisponible', $rendu);
        self::assertStringContainsString('disabled', $rendu);
    }
}
