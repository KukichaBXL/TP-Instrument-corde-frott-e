<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\Mime\Email;

/**
 * Extraction des liens des emails de compte (réinitialisation, vérification, changement d'adresse).
 */
trait LienEmailTestTrait
{
    /**
     * Chemin + requête du premier lien dont le chemin contient le fragment donné, lu dans le corps texte.
     */
    private static function lienDe(Email $email, string $fragmentDeChemin): string
    {
        $corps = (string) $email->getTextBody();
        self::assertSame(1, preg_match('#https?://\S+#', $corps), 'Aucun lien dans le corps texte de l\'email.');
        preg_match_all('#https?://[^\s]+#', $corps, $liens);

        foreach ($liens[0] as $lien) {
            $decode = html_entity_decode($lien);
            $chemin = (string) parse_url($decode, \PHP_URL_PATH);
            if (str_contains($chemin, $fragmentDeChemin)) {
                $requete = parse_url($decode, \PHP_URL_QUERY);

                return $chemin.(\is_string($requete) ? '?'.$requete : '');
            }
        }

        self::fail('Aucun lien contenant « '.$fragmentDeChemin.' » dans l\'email.');
    }
}
