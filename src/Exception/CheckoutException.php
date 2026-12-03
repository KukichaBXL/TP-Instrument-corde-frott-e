<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Commande impossible ; le message est affichable tel quel au client.
 */
final class CheckoutException extends \DomainException
{
    public static function emptyCart(): self
    {
        return new self('Votre panier est vide.');
    }

    public static function cartAdjusted(): self
    {
        return new self('Votre panier a été ajusté selon les disponibilités : vérifiez-le avant de commander.');
    }
}
