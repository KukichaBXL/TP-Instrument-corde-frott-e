<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Product;

/**
 * Ligne de panier en lecture seule (montants en centimes).
 */
final readonly class CartLine
{
    public function __construct(
        public Product $product,
        public int $quantity,
        public int $lineTotalInCents,
    ) {
    }
}
