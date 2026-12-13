<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * Demande de changement d'adresse e-mail validée (mot de passe actuel vérifié par le formulaire).
 */
final readonly class EmailChangeRequest
{
    public function __construct(public string $newEmail)
    {
    }

    /**
     * @param array<string, mixed> $data données validées du formulaire
     */
    public static function fromFormData(array $data): self
    {
        $email = $data['newEmail'] ?? null;

        return new self(\is_string($email) ? mb_strtolower(trim($email)) : '');
    }
}
