<?php

declare(strict_types=1);

namespace App\ValueObject;

use Symfony\Component\Intl\Countries;

/**
 * Adresse postale figée (objet-valeur) : copie d'une `Address` du carnet au moment de la commande.
 */
final readonly class PostalAddress
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public ?string $company,
        public string $line1,
        public ?string $line2,
        public string $postalCode,
        public string $city,
        public string $countryCode,
        public ?string $phone,
    ) {
    }

    public function getFullName(): string
    {
        return trim($this->firstName.' '.$this->lastName);
    }

    /**
     * Nom du pays en français ; le code ISO brut si le code est inconnu.
     */
    public function getCountryName(): string
    {
        return Countries::exists($this->countryCode) ? Countries::getName($this->countryCode, 'fr') : $this->countryCode;
    }

    /**
     * Lignes d'affichage, dans l'ordre postal, sans ligne vide.
     *
     * @return list<string>
     */
    public function toLines(): array
    {
        return array_values(array_filter([
            $this->getFullName(),
            $this->company,
            $this->line1,
            $this->line2,
            trim($this->postalCode.' '.$this->city),
            $this->getCountryName(),
        ], static fn (?string $ligne): bool => null !== $ligne && '' !== $ligne));
    }
}
