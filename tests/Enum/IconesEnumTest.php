<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\InstrumentCategory;
use App\Enum\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IconesEnumTest extends TestCase
{
    private const RACINE_ICONES = __DIR__.'/../../assets/icons';

    /** @return iterable<string, array{InstrumentCategory}> */
    public static function categories(): iterable
    {
        foreach (InstrumentCategory::cases() as $categorie) {
            yield $categorie->value => [$categorie];
        }
    }

    /** @return iterable<string, array{OrderStatus}> */
    public static function statuts(): iterable
    {
        foreach (OrderStatus::cases() as $statut) {
            yield $statut->value => [$statut];
        }
    }

    #[DataProvider('categories')]
    public function testChaqueCategorieAUneIconeTablerEnregistreeLocalement(InstrumentCategory $categorie): void
    {
        self::assertMatchesRegularExpression('/^tabler:[a-z0-9-]+$/', $categorie->icon());
        self::assertFileExists($this->fichier($categorie->icon()), 'L\'icône doit être importée dans assets/icons (aucun appel réseau).');
    }

    public function testLesCategoriesOntDesIconesDistinctes(): void
    {
        $icones = array_map(static fn (InstrumentCategory $c): string => $c->icon(), InstrumentCategory::cases());

        self::assertSame($icones, array_values(array_unique($icones)));
    }

    #[DataProvider('statuts')]
    public function testChaqueStatutAUneIconeEtUnTonConnus(OrderStatus $statut): void
    {
        self::assertFileExists($this->fichier($statut->icon()));
        self::assertContains($statut->tone(), ['success', 'warning', 'neutral', 'danger']);
    }

    public function testLesTonsDesStatutsPortentLeSens(): void
    {
        self::assertSame('warning', OrderStatus::PendingPayment->tone());
        self::assertSame('success', OrderStatus::Paid->tone());
        self::assertSame('success', OrderStatus::Shipped->tone());
        self::assertSame('danger', OrderStatus::Cancelled->tone());
    }

    #[DataProvider('statuts')]
    public function testLaFriseContientToujoursLeStatutCourantEnDernierOuSurLeParcours(OrderStatus $statut): void
    {
        self::assertContains($statut, $statut->timeline());
    }

    public function testLesStatutsFinauxTerminentLaFrise(): void
    {
        self::assertSame(OrderStatus::Cancelled, array_last(OrderStatus::Cancelled->timeline()));
        self::assertSame(OrderStatus::Refunded, array_last(OrderStatus::Refunded->timeline()));
        self::assertSame(OrderStatus::Shipped, array_last(OrderStatus::Paid->timeline()), 'Le parcours nominal va jusqu\'à l\'expédition.');
    }

    private function fichier(string $icone): string
    {
        return self::RACINE_ICONES.'/'.str_replace(':', '/', $icone).'.svg';
    }
}
