<?php

declare(strict_types=1);

namespace App\Service\Stock;

/**
 * Issue d'un ajustement de stock (aucune exception métier dans la transaction).
 */
enum StockAdjustmentOutcome
{
    case Applied;
    case WouldBeNegative;
    case ExceedsMaximum;
    case ProductGone;
}
