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

    /**
     * Icône Tabler (importée dans assets/icons/tabler/) ; le jeu n'a pas d'instrument à cordes,
     * on évoque donc la famille par la musique, la résonance et l'outil.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Violin => 'tabler:music',
            self::Viola => 'tabler:notes',
            self::Cello => 'tabler:waveform',
            self::DoubleBass => 'tabler:wave-sine',
            self::Bow => 'tabler:wand',
            self::Accessory => 'tabler:tools',
        };
    }
}
