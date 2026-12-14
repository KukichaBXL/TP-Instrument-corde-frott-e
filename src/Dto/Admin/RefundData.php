<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données d'un remboursement : motif interne facultatif et remise en stock des articles.
 */
final readonly class RefundData
{
    public function __construct(
        #[Assert\Length(max: 255, maxMessage: 'Le motif ne doit pas dépasser {{ limit }} caractères.')]
        #[Assert\Regex(pattern: '/^[^\r\n]*$/', message: 'Le motif ne doit pas contenir de retour à la ligne.')]
        public ?string $reason = null,
        public bool $restock = true,
    ) {
    }
}
