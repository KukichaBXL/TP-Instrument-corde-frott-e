<?php

declare(strict_types=1);

namespace App\Content;

/**
 * Crédit d'une photographie (obligation d'attribution des licences Creative Commons).
 */
final readonly class PhotoCredit
{
    public function __construct(
        public string $file,
        public string $subject,
        public string $author,
        public string $licence,
        public string $licenceUrl,
        public string $sourceUrl,
        public string $modified,
    ) {
    }
}
