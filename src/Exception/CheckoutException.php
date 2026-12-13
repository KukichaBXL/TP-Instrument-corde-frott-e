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

    public static function invalidAddress(): self
    {
        return new self("L'adresse de livraison choisie n'est pas valide.");
    }

    public static function emailNotVerified(): self
    {
        return new self("Confirmez votre adresse e-mail avant de passer commande : un lien vous a été envoyé à l'inscription.");
    }

    public static function cartAdjusted(): self
    {
        return new self('Votre panier a été ajusté selon les disponibilités : vérifiez-le avant de commander.');
    }
}
