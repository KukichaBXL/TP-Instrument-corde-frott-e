<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;

/**
 * Libellés traduits des énumérations affichées par la vitrine (catégorie, statut de commande, transporteur).
 *
 * Les méthodes `label()` des énumérations restent en français : elles servent au back-office, qui n'est pas traduit.
 */
final class EnumLabelExtension
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    /** Clé `enum.<classe_en_snake_case>.<valeur>`, par exemple `enum.order_status.paid`. */
    #[AsTwigFilter('enum_label')]
    public function label(\BackedEnum $case): string
    {
        return $this->translator->trans($this->key($case, ''), [], 'messages');
    }

    /** Pluriel (en-têtes de catalogue, pied de page) : clé `enum.<classe>_plural.<valeur>`. */
    #[AsTwigFilter('enum_plural')]
    public function plural(\BackedEnum $case): string
    {
        return $this->translator->trans($this->key($case, '_plural'), [], 'messages');
    }

    private function key(\BackedEnum $case, string $suffix): string
    {
        $short = (new \ReflectionClass($case))->getShortName();
        $snake = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $short));

        return \sprintf('enum.%s%s.%s', $snake, $suffix, $case->value);
    }
}
