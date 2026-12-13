<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;

/**
 * Saisie validée du formulaire de profil (prénom, nom, téléphone). Construite après validation du
 * formulaire (jamais hydratée par lui : Symfony Form ne sait pas écrire dans une classe `readonly`).
 */
final readonly class ProfileData
{
    public function __construct(
        public string $firstName = '',
        public string $lastName = '',
        public string $phone = '',
    ) {
    }

    /**
     * Valeurs initiales du formulaire.
     *
     * @return array{firstName: string, lastName: string, phone: string}
     */
    public static function formDataFor(User $user): array
    {
        return [
            'firstName' => $user->getFirstName() ?? '',
            'lastName' => $user->getLastName() ?? '',
            'phone' => $user->getPhone() ?? '',
        ];
    }

    /**
     * @param array<string, mixed> $data données validées du formulaire
     */
    public static function fromFormData(array $data): self
    {
        return new self(
            trim(self::text($data['firstName'] ?? null)),
            trim(self::text($data['lastName'] ?? null)),
            trim(self::text($data['phone'] ?? null)),
        );
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
