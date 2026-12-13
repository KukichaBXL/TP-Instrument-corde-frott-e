<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Nature d'un mouvement de stock (journal `stock_movement`).
 */
enum StockMovementType: string
{
    case Initial = 'initial';
    case Sale = 'sale';
    case Adjustment = 'adjustment';
    case RefundRestock = 'refund_restock';

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'Stock initial',
            self::Sale => 'Vente',
            self::Adjustment => 'Ajustement',
            self::RefundRestock => 'Remise en stock (remboursement)',
        };
    }
}
