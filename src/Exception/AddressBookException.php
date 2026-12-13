<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Opération impossible sur le carnet d'adresses ; le message est affichable tel quel au client.
 */
final class AddressBookException extends \DomainException
{
    public static function limitReached(int $limit): self
    {
        return new self(\sprintf('Vous ne pouvez pas enregistrer plus de %d adresses : supprimez-en une avant d\'en ajouter.', $limit));
    }
}
