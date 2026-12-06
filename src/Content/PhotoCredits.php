<?php

declare(strict_types=1);

namespace App\Content;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Crédits photographiques : lecture de assets/images/credits.json (source unique, tenue avec CREDITS.md).
 */
final class PhotoCredits
{
    /** @var list<PhotoCredit>|null */
    private ?array $credits = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%/assets/images/credits.json')]
        private readonly string $jsonFile,
    ) {
    }

    /**
     * @return list<PhotoCredit>
     */
    public function all(): array
    {
        if (null !== $this->credits) {
            return $this->credits;
        }

        $contenu = file_get_contents($this->jsonFile);
        if (false === $contenu) {
            throw new \RuntimeException(\sprintf('Fichier de crédits illisible : %s', $this->jsonFile));
        }

        /** @var list<array<string, string>> $lignes */
        $lignes = json_decode($contenu, true, 512, \JSON_THROW_ON_ERROR);

        $this->credits = array_map(
            static fn (array $ligne): PhotoCredit => new PhotoCredit(
                file: $ligne['fichier'],
                subject: $ligne['titre'],
                author: $ligne['auteur'],
                licence: $ligne['licence'],
                licenceUrl: $ligne['licenceUrl'],
                sourceUrl: $ligne['source'],
                modified: $ligne['modifications'],
            ),
            $lignes,
        );

        return $this->credits;
    }
}
