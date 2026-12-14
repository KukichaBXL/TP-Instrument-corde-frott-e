<?php

declare(strict_types=1);

namespace App\Tests\Locale;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Les fichiers français et anglais doivent porter exactement les mêmes clés, avec les mêmes variables.
 */
final class TraductionsTest extends TestCase
{
    private const DIR = __DIR__.'/../../translations';

    /**
     * @return iterable<string, array{string}>
     */
    public static function domaines(): iterable
    {
        yield 'vitrine (messages)' => ['messages+intl-icu'];
        yield 'contraintes (validators)' => ['validators'];
    }

    #[DataProvider('domaines')]
    public function testLesDeuxLanguesOntLesMemesCles(string $domaine): void
    {
        $fr = $this->aplatir($this->charger($domaine, 'fr'));
        $en = $this->aplatir($this->charger($domaine, 'en'));

        self::assertSame([], array_values(array_diff(array_keys($fr), array_keys($en))), 'Clés absentes de la version anglaise.');
        self::assertSame([], array_values(array_diff(array_keys($en), array_keys($fr))), 'Clés absentes de la version française.');
    }

    #[DataProvider('domaines')]
    public function testLesVariablesSontIdentiques(string $domaine): void
    {
        $fr = $this->aplatir($this->charger($domaine, 'fr'));
        $en = $this->aplatir($this->charger($domaine, 'en'));

        foreach ($fr as $cle => $texte) {
            self::assertSame($this->variables($texte), $this->variables($en[$cle] ?? ''), \sprintf('Variables différentes pour « %s ».', $cle));
        }
    }

    #[DataProvider('domaines')]
    public function testAucuneTraductionVide(string $domaine): void
    {
        foreach (['fr', 'en'] as $langue) {
            foreach ($this->aplatir($this->charger($domaine, $langue)) as $cle => $texte) {
                self::assertNotSame('', trim($texte), \sprintf('Traduction vide (%s) : %s', $langue, $cle));
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function charger(string $domaine, string $langue): array
    {
        $fichier = \sprintf('%s/%s.%s.yaml', self::DIR, $domaine, $langue);
        self::assertFileExists($fichier);

        return Yaml::parseFile($fichier);
    }

    /**
     * @param array<string, mixed> $arbre
     *
     * @return array<string, string>
     */
    private function aplatir(array $arbre, string $prefixe = ''): array
    {
        $plat = [];
        foreach ($arbre as $cle => $valeur) {
            $chemin = '' === $prefixe ? (string) $cle : $prefixe.'.'.$cle;
            if (\is_array($valeur)) {
                $plat += $this->aplatir($valeur, $chemin);
            } else {
                $plat[$chemin] = (string) $valeur;
            }
        }

        return $plat;
    }

    /**
     * Noms des variables d'un message : `{nom}` (ICU) et `{{ nom }}` (validateur), sans les mots-clés ICU.
     *
     * @return list<string>
     */
    private function variables(string $texte): array
    {
        // ICU : `{nom}` ou `{nom, select|plural|…` ; un texte d'option comme `{Bonjour,}` n'est pas une variable.
        preg_match_all('/\{\{\s*(\w+)\s*\}\}|\{(\w+)\s*(?:\}|,\s*(?:select|plural|selectordinal|number|date|time)\b)/', $texte, $m);
        $noms = array_unique(array_filter(array_merge($m[1], $m[2]), static fn (string $n): bool => '' !== $n));
        sort($noms);

        return $noms;
    }
}
