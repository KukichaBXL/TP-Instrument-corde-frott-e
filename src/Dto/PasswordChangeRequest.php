<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * Changement de mot de passe validé (mot de passe actuel vérifié, nouveau mot de passe conforme à
 * `StrongPassword`). Construit après validation du formulaire.
 */
final readonly class PasswordChangeRequest
{
    public function __construct(
        #[\SensitiveParameter] public string $currentPassword,
        #[\SensitiveParameter] public string $newPassword,
    ) {
    }

    /**
     * @param array<string, mixed> $data données validées du formulaire
     */
    public static function fromFormData(array $data): self
    {
        $courant = $data['currentPassword'] ?? null;
        $nouveau = $data['newPassword'] ?? null;

        return new self(\is_string($courant) ? $courant : '', \is_string($nouveau) ? $nouveau : '');
    }
}
