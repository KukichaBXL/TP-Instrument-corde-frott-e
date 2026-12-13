<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use App\Enum\StockAdjustmentReason;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Ajustement manuel de stock : variation signée, motif obligatoire.
 */
final readonly class StockAdjustment
{
    public const MAX_STOCK = 100000;

    public function __construct(
        #[Assert\NotEqualTo(0, message: 'La variation ne peut pas être nulle.')]
        #[Assert\Range(min: -self::MAX_STOCK, max: self::MAX_STOCK, notInRangeMessage: 'La variation doit être comprise entre {{ min }} et {{ max }}.')]
        public int $delta,
        #[Assert\NotNull(message: 'Veuillez choisir un motif.')]
        public ?StockAdjustmentReason $reason,
        #[Assert\Length(max: 255, maxMessage: 'Le commentaire ne doit pas dépasser {{ limit }} caractères.')]
        public ?string $comment = null,
    ) {
    }

    #[Assert\Callback]
    public function validateComment(ExecutionContextInterface $context): void
    {
        if (StockAdjustmentReason::Other === $this->reason && '' === trim((string) $this->comment)) {
            $context->buildViolation('Précisez le motif dans le commentaire.')
                ->atPath('comment')
                ->addViolation();
        }
    }
}
