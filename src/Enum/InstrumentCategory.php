<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Catégories d'instruments à cordes frottées (codes stables, indépendants de la langue d'affichage).
 */
enum InstrumentCategory: string
{
    case Violin = 'violin';
    case Viola = 'viola';
    case Cello = 'cello';
    case DoubleBass = 'double_bass';
    case Bow = 'bow';
    case Accessory = 'accessory';

    public function label(): string
    {
        return match ($this) {
            self::Violin => 'Violon',
            self::Viola => 'Alto',
            self::Cello => 'Violoncelle',
            self::DoubleBass => 'Contrebasse',
            self::Bow => 'Archet',
            self::Accessory => 'Accessoire',
        };
    }
}
