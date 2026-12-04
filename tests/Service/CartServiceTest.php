<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Service\CartService;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\Uuid;

final class CartServiceTest extends TestCase
{
    private Session $session;
    private RequestStack $requestStack;

    /** @var array<string, Product> Produits « en base » simulés, indexés par UUID RFC 4122. */
    private array $catalogue = [];

    /** @var ProductRepository&Stub */
    private ProductRepository $repository;
    private CartService $service;

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($this->session);
        $this->requestStack = new RequestStack();
        $this->requestStack->push($request);

        $this->catalogue = [];
        $this->repository = $this->createStub(ProductRepository::class);
        $this->repository->method('find')->willReturnCallback(
            fn (mixed $id): ?Product => $this->catalogue[$id instanceof Uuid ? $id->toRfc4122() : (string) $id] ?? null
        );
        $this->repository->method('findIndexedByIds')->willReturnCallback(function (array $ids): array {
            $resultat = [];
            foreach ($ids as $id) {
                $cle = $id->toRfc4122();
                if (isset($this->catalogue[$cle])) {
                    $resultat[$cle] = $this->catalogue[$cle];
                }
            }

            return $resultat;
        });

        $this->service = new CartService($this->requestStack, $this->repository);
    }

    private function produit(int $prixEnCentimes, int $stock): Product
    {
        $produit = (new Product())->setName('Produit test')->setPriceInCents($prixEnCentimes)->setStock($stock);
        $this->catalogue[$produit->getId()->toRfc4122()] = $produit;

        return $produit;
    }

    /** @return array<mixed> */
    private function sessionPanier(): array
    {
        return $this->session->get(CartService::SESSION_KEY, []);
    }

    public function testPanierVideRetourneUnPanierVide(): void
    {
        $panier = $this->service->getCart();

        self::assertSame([], $panier->lines, 'Aucune ligne attendue.');
        self::assertSame(0, $panier->subtotalInCents, 'Le sous-total doit valoir 0.');
        self::assertSame(0, $panier->totalQuantity, 'La quantité totale doit valoir 0.');
        self::assertTrue($panier->isEmpty(), 'Le panier doit être vide.');
        self::assertFalse($panier->adjusted, "Un panier vide n'est pas ajusté.");
    }

    public function testAjoutNouveauProduitEcritEnSession(): void
    {
        $produit = $this->produit(1999, 5);

        self::assertSame(1, $this->service->add($produit), 'La quantité effective doit être 1.');
        self::assertSame([$produit->getId()->toRfc4122() => 1], $this->sessionPanier(), 'La session doit contenir [uuid => 1].');
    }

    public function testAjoutDuMemeProduitCumuleLesQuantites(): void
    {
        $produit = $this->produit(1999, 9);

        $this->service->add($produit, 2);
        $effective = $this->service->add($produit, 3);

        self::assertSame(5, $effective, 'Les quantités doivent se cumuler.');
        self::assertSame([$produit->getId()->toRfc4122() => 5], $this->sessionPanier());
    }

    public function testAjoutPlafonneAuStock(): void
    {
        $produit = $this->produit(1000, 3);

        self::assertSame(3, $this->service->add($produit, 5), 'La quantité doit être plafonnée au stock.');
    }

    public function testAjoutPlafonneAuMaximumParLigne(): void
    {
        $produit = $this->produit(1000, 50);

        self::assertSame(CartService::MAX_QUANTITY_PER_LINE, $this->service->add($produit, 25), 'Plafond de 10 attendu.');
        self::assertSame(10, $this->service->add($produit, 1), 'Le cumul reste plafonné à 10.');
    }

    public function testAjoutProduitEnRuptureEstRefuse(): void
    {
        $produit = $this->produit(1000, 0);

        self::assertSame(0, $this->service->add($produit), 'Un produit en rupture doit être refusé.');
        self::assertSame([], $this->sessionPanier(), 'La session ne doit pas changer.');
    }

    public function testAjoutAvecQuantiteNulleOuNegativeLeveUneException(): void
    {
        $produit = $this->produit(1000, 5);

        foreach ([0, -3] as $quantite) {
            try {
                $this->service->add($produit, $quantite);
                self::fail(\sprintf('Une InvalidArgumentException était attendue pour la quantité %d.', $quantite));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame([], $this->sessionPanier());
    }

    public function testSetQuantityMetAJourEtPlafonne(): void
    {
        $produit = $this->produit(1000, 4);
        $id = $produit->getId();

        self::assertSame(2, $this->service->setQuantity($id, 2), 'Mise à jour simple.');
        self::assertSame([$id->toRfc4122() => 2], $this->sessionPanier());
        self::assertSame(4, $this->service->setQuantity($id, 8), 'Plafonnement au stock.');
    }

    public function testSetQuantityNulleOuNegativeRetireLaLigne(): void
    {
        $produit = $this->produit(1000, 4);
        $id = $produit->getId();

        $this->service->add($produit, 2);
        self::assertSame(0, $this->service->setQuantity($id, 0), '0 doit retirer la ligne.');
        self::assertSame([], $this->sessionPanier());

        $this->service->add($produit, 2);
        self::assertSame(0, $this->service->setQuantity($id, -1), 'Une quantité négative doit retirer la ligne.');
        self::assertSame([], $this->sessionPanier());
    }

    public function testSetQuantityProduitInconnuRetireLaLigne(): void
    {
        $produit = $this->produit(1000, 4);
        $this->service->add($produit, 2);
        unset($this->catalogue[$produit->getId()->toRfc4122()]);

        self::assertSame(0, $this->service->setQuantity($produit->getId(), 3), 'Produit inconnu : retour 0.');
        self::assertSame([], $this->sessionPanier(), 'La ligne doit être retirée.');
    }

    public function testRemoveEtClear(): void
    {
        $a = $this->produit(100, 5);
        $b = $this->produit(200, 5);
        $this->service->add($a);
        $this->service->add($b);

        $this->service->remove($a->getId());
        self::assertSame([$b->getId()->toRfc4122() => 1], $this->sessionPanier(), 'Seule la ligne A est retirée.');

        $this->service->remove(Uuid::v7());
        self::assertSame([$b->getId()->toRfc4122() => 1], $this->sessionPanier(), 'Retirer un absent est sans effet.');

        $this->service->clear();
        self::assertFalse($this->session->has(CartService::SESSION_KEY), 'clear() doit supprimer la clé.');
    }

    public function testTotauxEnEntiersEtOrdreConserve(): void
    {
        $stylo = $this->produit(1999, 10);
        $violon = $this->produit(450000, 5);
        $this->service->add($stylo, 2);
        $this->service->add($violon, 1);

        $panier = $this->service->getCart();

        self::assertCount(2, $panier->lines);
        self::assertSame($stylo, $panier->lines[0]->product, "L'ordre d'insertion doit être conservé.");
        self::assertSame($violon, $panier->lines[1]->product);
        self::assertSame(3998, $panier->lines[0]->lineTotalInCents);
        self::assertSame(450000, $panier->lines[1]->lineTotalInCents);
        self::assertSame(453998, $panier->subtotalInCents, '2 x 1999 + 1 x 450000 = 453998 centimes.');
        self::assertSame(3, $panier->totalQuantity);
        self::assertFalse($panier->adjusted);
    }

    public function testGetCartNettoieLesDonneesInvalides(): void
    {
        $valide = $this->produit(500, 5);
        $fantome = Uuid::v7();
        $this->session->set(CartService::SESSION_KEY, [
            'pas-un-uuid' => 2,
            Uuid::v7()->toRfc4122() => 'abc',
            Uuid::v7()->toRfc4122() => 0,
            $fantome->toRfc4122() => 3, // absent du repository
            $valide->getId()->toRfc4122() => 2,
        ]);

        $panier = $this->service->getCart();

        self::assertTrue($panier->adjusted, 'Le panier doit être signalé comme ajusté.');
        self::assertCount(1, $panier->lines);
        self::assertSame([$valide->getId()->toRfc4122() => 2], $this->sessionPanier(), 'La session doit être nettoyée.');
    }

    public function testGetCartAjusteSelonLeStock(): void
    {
        $baisse = $this->produit(100, 5);
        $epuise = $this->produit(100, 5);
        $intact = $this->produit(100, 5);
        $this->service->add($baisse, 5);
        $this->service->add($epuise, 2);
        $this->service->add($intact, 1);

        $baisse->setStock(2);
        $epuise->setStock(0);

        $panier = $this->service->getCart();

        self::assertTrue($panier->adjusted);
        self::assertCount(2, $panier->lines, 'La ligne en rupture est retirée.');
        self::assertSame(2, $panier->lines[0]->quantity, 'Quantité ramenée au stock.');
        self::assertSame([
            $baisse->getId()->toRfc4122() => 2,
            $intact->getId()->toRfc4122() => 1,
        ], $this->sessionPanier());

        self::assertFalse($this->service->getCart()->adjusted, "Un panier intact n'est pas ajusté.");
    }

    public function testGetCartUneSeuleRequeteProduits(): void
    {
        $a = $this->produit(100, 5);
        $b = $this->produit(200, 5);
        $this->service->add($a);
        $this->service->add($b);

        $repository = $this->createMock(ProductRepository::class);
        $repository->expects(self::once())->method('findIndexedByIds')
            ->with(self::callback(static fn (array $ids): bool => 2 === \count($ids)))
            ->willReturn([$a->getId()->toRfc4122() => $a, $b->getId()->toRfc4122() => $b]);

        (new CartService($this->requestStack, $repository))->getCart();
    }

    public function testGetCartPanierVideNInterrogePasLeRepository(): void
    {
        $repository = $this->createMock(ProductRepository::class);
        $repository->expects(self::never())->method('findIndexedByIds');

        (new CartService($this->requestStack, $repository))->getCart();
    }

    public function testGetTotalQuantitySansSessionPrecedenteNeDemarrePasLaSession(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $request = new Request(); // aucun cookie de session
        $request->setSession($session);
        $pile = new RequestStack();
        $pile->push($request);

        self::assertSame(0, (new CartService($pile, $this->repository))->getTotalQuantity());
        self::assertFalse($session->isStarted(), 'La session ne doit pas être démarrée.');
    }

    public function testGetTotalQuantityAdditionneLesQuantitesDeLaSession(): void
    {
        $this->session->set(CartService::SESSION_KEY, [
            Uuid::v7()->toRfc4122() => 2,
            Uuid::v7()->toRfc4122() => 3,
        ]);
        $request = new Request(cookies: [$this->session->getName() => 'abc']);
        $request->setSession($this->session);
        $pile = new RequestStack();
        $pile->push($request);

        self::assertSame(5, (new CartService($pile, $this->repository))->getTotalQuantity());
    }
}
