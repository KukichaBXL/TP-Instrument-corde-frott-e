<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Address;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Adresses de démo. Insertion directe (sans `AddressBook`) : l'appelant désigne l'adresse par défaut
 * avec `parDefaut()`.
 *
 * @extends PersistentObjectFactory<Address>
 */
final class AddressFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Address::class;
    }

    public function parDefaut(): static
    {
        return $this->afterInstantiate(static function (Address $address): void {
            $address->markAsDefault(true);
        });
    }

    protected function defaults(): array
    {
        return [
            'owner' => UserFactory::new(),
            'label' => 'Domicile',
            'firstName' => self::faker()->firstName(),
            'lastName' => self::faker()->lastName(),
            'line1' => self::faker()->streetAddress(),
            'postalCode' => (string) self::faker()->numberBetween(1000, 9999),
            'city' => self::faker()->city(),
            'countryCode' => self::faker()->randomElement(['FR', 'BE', 'LU', 'CH', 'MC']),
        ];
    }
}
