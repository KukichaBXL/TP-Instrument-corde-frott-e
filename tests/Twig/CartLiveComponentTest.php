<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Factory\ProductFactory;
use App\Tests\Support\PanierTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CartLiveComponentTest extends WebTestCase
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

    public function testLeSousTotalEstCalculeCoteServeurEnCentimes(): void
    {
        $a = ProductFactory::createOne(['name' => 'Produit A', 'priceInCents' => 1999, 'stock' => 10]);
        $b = ProductFactory::createOne(['name' => 'Produit B', 'priceInCents' => 1, 'stock' => 10]);
        $this->remplirPanier($this->client, [[$a, 3], [$b, 2]]);

        $rendu = $this->createLiveComponent('CartLiveComponent', [], $this->client)->render();

        // 3 x 1999 + 2 x 1 = 5999 centimes
        self::assertStringContainsString('59,99', $this->normaliser((string) $rendu), 'Le sous-total doit valoir 59,99 €.');
        self::assertStringContainsString('5 articles', (string) $rendu, 'Le nombre total d\'articles doit apparaître.');
    }

    public function testLePanierVideAfficheUnMessage(): void
    {
        $rendu = $this->createLiveComponent('CartLiveComponent', [], $this->client)->render();

        self::assertStringContainsString('Votre panier est vide.', (string) $rendu);
    }

    public function testIncrementAugmenteLaQuantiteEtEmetUnEvenement(): void
    {
        $produit = ProductFactory::createOne(['priceInCents' => 1000, 'stock' => 10]);
        $this->remplirPanier($this->client, [[$produit, 2]]);

        $composant = $this->createLiveComponent('CartLiveComponent', [], $this->client);
        $composant->call('increment', ['productId' => $produit->getId()->toRfc4122()]);

        self::assertSame([$produit->getId()->toRfc4122() => 3], $this->lirePanier($this->client), 'La quantité doit passer de 2 à 3.');
        self::assertNotNull($composant->getEmittedEvent($composant->render(), 'cart:updated'), 'L\'événement cart:updated doit être émis.');
    }

    public function testIncrementEstPlafonneAuStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 3]);
        $this->remplirPanier($this->client, [[$produit, 3]]);

        $this->createLiveComponent('CartLiveComponent', [], $this->client)
            ->call('increment', ['productId' => $produit->getId()->toRfc4122()]);

        self::assertSame([$produit->getId()->toRfc4122() => 3], $this->lirePanier($this->client), 'La quantité ne doit pas dépasser le stock.');
    }

    public function testIncrementEstPlafonneADixMemeAvecUnGrosStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 50]);
        $this->remplirPanier($this->client, [[$produit, 10]]);

        $this->createLiveComponent('CartLiveComponent', [], $this->client)
            ->call('increment', ['productId' => $produit->getId()->toRfc4122()]);

        self::assertSame([$produit->getId()->toRfc4122() => 10], $this->lirePanier($this->client), 'Le plafond par ligne est de 10.');
    }

    public function testDecrementDiminueLaQuantite(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $this->remplirPanier($this->client, [[$produit, 4]]);

        $this->createLiveComponent('CartLiveComponent', [], $this->client)
            ->call('decrement', ['productId' => $produit->getId()->toRfc4122()]);

        self::assertSame([$produit->getId()->toRfc4122() => 3], $this->lirePanier($this->client));
    }

    public function testDecrementDeUnRetireLaLigne(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $this->remplirPanier($this->client, [[$produit, 1]]);

        $this->createLiveComponent('CartLiveComponent', [], $this->client)
            ->call('decrement', ['productId' => $produit->getId()->toRfc4122()]);

        self::assertSame([], $this->lirePanier($this->client), 'Décrémenter une quantité de 1 doit retirer la ligne.');
    }

    public function testIncrementSurUneLigneAbsenteNeChangeRien(): void
    {
        $present = ProductFactory::createOne(['stock' => 10]);
        $absent = ProductFactory::createOne(['stock' => 10]);
        $this->remplirPanier($this->client, [[$present, 2]]);

        $this->createLiveComponent('CartLiveComponent', [], $this->client)
            ->call('increment', ['productId' => $absent->getId()->toRfc4122()]);

        self::assertSame([$present->getId()->toRfc4122() => 2], $this->lirePanier($this->client), 'Un produit absent du panier ne doit pas être ajouté.');
    }

    public function testRemoveRetireUniquementLaLigneVisee(): void
    {
        $a = ProductFactory::createOne(['stock' => 10]);
        $b = ProductFactory::createOne(['stock' => 10]);
        $this->remplirPanier($this->client, [[$a, 2], [$b, 1]]);

        $this->createLiveComponent('CartLiveComponent', [], $this->client)
            ->call('remove', ['productId' => $a->getId()->toRfc4122()]);

        self::assertSame([$b->getId()->toRfc4122() => 1], $this->lirePanier($this->client));
    }

    public function testClearVideLePanier(): void
    {
        $a = ProductFactory::createOne(['stock' => 10]);
        $b = ProductFactory::createOne(['stock' => 10]);
        $this->remplirPanier($this->client, [[$a, 2], [$b, 1]]);

        $composant = $this->createLiveComponent('CartLiveComponent', [], $this->client)->call('clear');

        self::assertSame([], $this->lirePanier($this->client));
        self::assertStringContainsString('Votre panier est vide.', (string) $composant->render());
    }

    public function testUnIdentifiantInvalideEstRefuse(): void
    {
        $this->client->catchExceptions(false);
        $composant = $this->createLiveComponent('CartLiveComponent', [], $this->client);

        $this->expectException(BadRequestHttpException::class);
        $composant->call('remove', ['productId' => 'pas-un-uuid']);
    }

    private function normaliser(string $html): string
    {
        return preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', html_entity_decode($html)) ?? '';
    }
}
