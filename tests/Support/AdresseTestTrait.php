<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Address;
use App\Entity\User;
use App\Factory\AddressFactory;
use App\ValueObject\PostalAddress;

/**
 * Adresses de livraison pour les tests (snapshot de commande ou carnet d'un client).
 */
trait AdresseTestTrait
{
    private static function adresse(): PostalAddress
    {
        return new PostalAddress('Camille', 'Dupont', null, '8, rue Haute', null, '1000', 'Bruxelles', 'BE', null);
    }

    /** Adresse par défaut (persistée) du client donné. */
    private static function carnet(User $client): Address
    {
        return AddressFactory::new(['owner' => $client])->parDefaut()->create();
    }
}
