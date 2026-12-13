<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Motif d'un ajustement manuel de stock.
 */
enum StockAdjustmentReason: string
{
    case Reception = 'reception';
    case Inventory = 'inventory';
    case Damage = 'damage';
    case CustomerReturn = 'customer_return';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Reception => 'Réception de marchandise',
            self::Inventory => 'Correction d\'inventaire',
            self::Damage => 'Casse ou perte',
            self::CustomerReturn => 'Retour client',
            self::Other => 'Autre (précisez)',
        };
    }
}
