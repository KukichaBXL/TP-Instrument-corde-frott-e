<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Traitement d'un message de contact par la maison.
 */
enum ContactRequestStatus: string
{
    case New = 'new';
    case Read = 'read';
    case Processed = 'processed';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Nouveau',
            self::Read => 'Lu',
            self::Processed => 'Traité',
        };
    }

    /** Icône Tabler (le libellé reste affiché : l'icône n'est jamais seule porteuse de l'information). */
    public function icon(): string
    {
        return match ($this) {
            self::New => 'tabler:mail',
            self::Read => 'tabler:eye',
            self::Processed => 'tabler:check',
        };
    }
}
