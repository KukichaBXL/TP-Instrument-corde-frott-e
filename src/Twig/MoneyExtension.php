<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;

/**
 * Formate un montant en centimes (entier) en euros, sans jamais passer par un float.
 * Le format suit la langue courante : « 1 234,56 € » en français, « €1,234.56 » en anglais.
 */
final class MoneyExtension
{
    public function __construct(private readonly ?TranslatorInterface $translator = null)
    {
    }

    #[AsTwigFilter('price')]
    public function formatPrice(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);

        if ('en' === $this->translator?->getLocale()) {
            return \sprintf('%s€%s.%02d', $sign, number_format(intdiv($abs, 100), 0, '', ','), $abs % 100);
        }

        $euros = number_format(intdiv($abs, 100), 0, '', "\u{202F}");

        return \sprintf("%s%s,%02d\u{00A0}€", $sign, $euros, $abs % 100);
    }
}
