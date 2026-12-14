<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Opération impossible sur le carnet d'adresses. Le message (français) sert aux journaux et aux tests ;
 * l'affichage au client passe par la clé `flash.address.limit_reached` (paramètre `limit`).
 */
final class AddressBookException extends \DomainException
{
    private function __construct(string $message, public readonly int $limit)
    {
        parent::__construct($message);
    }

    public static function limitReached(int $limit): self
    {
        return new self(\sprintf('Vous ne pouvez pas enregistrer plus de %d adresses : supprimez-en une avant d\'en ajouter.', $limit), $limit);
    }
}
