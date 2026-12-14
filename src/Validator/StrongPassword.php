<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraints\Compound;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Règle commune aux nouveaux mots de passe (inscription, changement, réinitialisation) :
 * 8 caractères minimum, au moins un chiffre et au moins un caractère spécial
 * (ni lettre, ni chiffre, ni espace), sans autre exigence.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::TARGET_PARAMETER | \Attribute::IS_REPEATABLE)]
final class StrongPassword extends Compound
{
    public const int MIN_LENGTH = 8;

    /**
     * @param array<string, mixed> $options
     *
     * @return list<\Symfony\Component\Validator\Constraint>
     */
    protected function getConstraints(array $options): array
    {
        return [
            new NotBlank(message: 'validator.password.blank'),
            new Length(
                min: self::MIN_LENGTH,
                max: 4096,
                minMessage: 'validator.password.min',
            ),
            new Regex(
                pattern: '/\d/',
                message: 'validator.password.digit',
            ),
            new Regex(
                pattern: '/[^\p{L}\p{N}\s]/u',
                message: 'validator.password.special',
            ),
        ];
    }
}
