<?php

declare(strict_types=1);

namespace App\Locale;

/**
 * Valide un chemin de redirection fourni par le client : seul un chemin relatif du site est accepté
 * (pas de redirection ouverte).
 */
final class SafeRedirectPath
{
    /**
     * @return string|null le chemin demandé s'il est sûr, sinon `null`
     */
    public static function sanitize(mixed $path): ?string
    {
        if (!\is_string($path) || '' === $path || '/' !== $path[0]) {
            return null;
        }

        // « // » et « /\ » désignent un autre hôte ; les caractères de contrôle (tabulation, retour chariot)
        // sont retirés par les navigateurs et pourraient reconstituer « // » ; l'antislash est refusé partout.
        if (str_starts_with($path, '//') || 1 === preg_match('/[\x00-\x1f\x7f\\\\]/', $path)) {
            return null;
        }

        return $path;
    }
}
