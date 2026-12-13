<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Order;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Simule une commande antérieure à l'ADR 0007 (colonnes `shipping_*` à NULL).
 */
trait CommandeSansAdresseTestTrait
{
    private function effacerAdresseDeLivraison(Order $commande): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $colonnes = ['first_name', 'last_name', 'company', 'line1', 'line2', 'postal_code', 'city', 'country_code', 'phone'];
        $affectations = implode(', ', array_map(static fn (string $c): string => 'shipping_'.$c.' = NULL', $colonnes));
        $em->getConnection()->executeStatement('UPDATE `order` SET '.$affectations.' WHERE id = ?', [$commande->getId()->toBinary()]);
        $em->clear();
    }
}
