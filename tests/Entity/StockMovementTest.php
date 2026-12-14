<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\StockMovement;
use App\Entity\User;
use App\Enum\StockAdjustmentReason;
use App\Enum\StockMovementType;
use PHPUnit\Framework\TestCase;

final class StockMovementTest extends TestCase
{
    private function produit(string $nom = 'Violon A'): Product
    {
        return (new Product())->setName($nom);
    }

    public function testLeMouvementInitialPorteLeStockSaisiCommeVariationEtCommeStockResultant(): void
    {
        $mouvement = StockMovement::initial($this->produit(), 7);

        self::assertSame(StockMovementType::Initial, $mouvement->getType());
        self::assertSame(7, $mouvement->getQuantity());
        self::assertSame(7, $mouvement->getStockAfter());
        self::assertNull($mouvement->getReason());
        self::assertNull($mouvement->getRelatedOrder());
    }

    public function testLeNomDuProduitEstFigeAuMomentDuMouvement(): void
    {
        $produit = $this->produit('Violon A');
        $mouvement = StockMovement::initial($produit, 3);

        $produit->setName('Violon renommé');

        self::assertSame('Violon A', $mouvement->getProductName(), 'Le snapshot du nom ne doit pas suivre le produit.');
    }

    public function testUneVenteEstToujoursUneVariationNegativeMemeSiLaQuantiteEstPositive(): void
    {
        $commande = (new \ReflectionClass(Order::class))->newInstanceWithoutConstructor();

        $mouvement = StockMovement::sale($this->produit(), 2, 3, $commande);

        self::assertSame(-2, $mouvement->getQuantity());
        self::assertSame(3, $mouvement->getStockAfter());
        self::assertSame(StockMovementType::Sale, $mouvement->getType());
        self::assertSame($commande, $mouvement->getRelatedOrder());
    }

    public function testUneRemiseEnStockEstToujoursUneVariationPositive(): void
    {
        $commande = (new \ReflectionClass(Order::class))->newInstanceWithoutConstructor();

        $mouvement = StockMovement::refundRestock($this->produit(), -4, 9, $commande);

        self::assertSame(4, $mouvement->getQuantity());
        self::assertSame(StockMovementType::RefundRestock, $mouvement->getType());
    }

    public function testUnAjustementConserveLeSigneLeMotifLeCommentaireEtLAuteur(): void
    {
        $auteur = new User();

        $mouvement = StockMovement::adjustment($this->produit(), -2, 1, StockAdjustmentReason::Damage, 'Corde cassée', $auteur);

        self::assertSame(-2, $mouvement->getQuantity());
        self::assertSame(StockAdjustmentReason::Damage, $mouvement->getReason());
        self::assertSame('Corde cassée', $mouvement->getComment());
        self::assertSame($auteur, $mouvement->getAuthor());
        self::assertSame(StockMovementType::Adjustment, $mouvement->getType());
    }

    public function testUnMouvementNulEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        StockMovement::initial($this->produit(), 0);
    }

    public function testUnStockResultantNegatifEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        StockMovement::adjustment($this->produit(), -5, -1, StockAdjustmentReason::Inventory, null, new User());
    }

    public function testLEntiteEstImmuableAucunSetterNiMethodeDeModification(): void
    {
        $methodes = array_map(
            static fn (\ReflectionMethod $m): string => $m->getName(),
            (new \ReflectionClass(StockMovement::class))->getMethods(\ReflectionMethod::IS_PUBLIC),
        );

        $mutateurs = array_filter($methodes, static fn (string $nom): bool => 1 === preg_match('/^(set|add|remove|update|change)/', $nom));

        self::assertSame([], array_values($mutateurs), 'Un mouvement de stock ne doit exposer aucun mutateur.');
        self::assertTrue((new \ReflectionClass(StockMovement::class))->getConstructor()?->isPrivate(), 'Le constructeur doit rester privé (constructeurs nommés).');
    }

    public function testLaDateEstRenseigneeALaCreation(): void
    {
        $avant = new \DateTimeImmutable('-2 seconds');

        $mouvement = StockMovement::initial($this->produit(), 1);

        self::assertGreaterThanOrEqual($avant, $mouvement->getCreatedAt());
    }
}
