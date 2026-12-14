<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Note interne d'une commande (jamais visible du client).
 */
final readonly class OrderNoteData
{
    public const MAX_LENGTH = 5000;

    public function __construct(
        #[Assert\Length(max: self::MAX_LENGTH, maxMessage: 'La note ne doit pas dépasser {{ limit }} caractères.')]
        public ?string $note = null,
    ) {
    }
}
