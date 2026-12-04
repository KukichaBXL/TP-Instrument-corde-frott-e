<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

/**
 * Formate un montant en centimes (entier) en euros, sans jamais passer par un float.
 */
final class MoneyExtension
{
    #[AsTwigFilter('price')]
    public function formatPrice(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);
        $euros = number_format(intdiv($abs, 100), 0, '', "\u{202F}");

        return \sprintf("%s%s,%02d\u{00A0}€", $sign, $euros, $abs % 100);
    }
}
