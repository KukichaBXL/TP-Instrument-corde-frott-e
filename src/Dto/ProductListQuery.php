<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\InstrumentCategory;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Paramètres de la liste du catalogue (?category=violin&page=2).
 */
final readonly class ProductListQuery
{
    public function __construct(
        public ?InstrumentCategory $category = null,
        #[Assert\Positive]
        public int $page = 1,
    ) {
    }
}
