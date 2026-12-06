<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * Message du formulaire de contact, construit après validation du formulaire (jamais hydraté par lui).
 */
final readonly class ContactMessage
{
    public function __construct(
        public string $name,
        public string $email,
        public string $subject,
        public string $message,
    ) {
    }

    /**
     * @param array<string, mixed> $data données validées du formulaire
     */
    public static function fromFormData(array $data): self
    {
        return new self(
            trim(self::text($data['name'] ?? null)),
            trim(self::text($data['email'] ?? null)),
            trim(self::text($data['subject'] ?? null)),
            trim(self::text($data['message'] ?? null)),
        );
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
