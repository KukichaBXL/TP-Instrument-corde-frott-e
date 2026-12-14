<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Commande impossible. Le message (français) sert aux journaux et aux tests ; l'affichage au client passe
 * par la clé de traduction `translationKey` (domaine `messages`).
 */
final class CheckoutException extends \DomainException
{
    private function __construct(string $message, public readonly string $translationKey)
    {
        parent::__construct($message);
    }

    public static function emptyCart(): self
    {
        return new self('Votre panier est vide.', 'flash.cart.empty');
    }

    public static function invalidAddress(): self
    {
        return new self("L'adresse de livraison choisie n'est pas valide.", 'flash.checkout.address_invalid');
    }

    public static function emailNotVerified(): self
    {
        return new self("Confirmez votre adresse e-mail avant de passer commande : un lien vous a été envoyé à l'inscription.", 'flash.checkout.verify_first');
    }

    public static function cartAdjusted(): self
    {
        return new self('Votre panier a été ajusté selon les disponibilités : vérifiez-le avant de commander.', 'flash.checkout.cart_adjusted');
    }
}
