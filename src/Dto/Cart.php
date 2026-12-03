<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * Panier enrichi en lecture seule (montants en centimes).
 */
final readonly class Cart
{
    /**
     * @param list<CartLine> $lines
     * @param bool           $adjusted vrai si des lignes ont été corrigées (stock, produit supprimé, données invalides)
     */
    public function __construct(
        public array $lines,
        public int $subtotalInCents,
        public int $totalQuantity,
        public bool $adjusted = false,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->lines;
    }
}
