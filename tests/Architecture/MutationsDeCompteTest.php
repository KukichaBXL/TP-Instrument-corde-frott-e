<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Le mot de passe et l'état « adresse vérifiée » d'un compte ne changent que par les services de compte
 * (ADR 0007) : ils vérifient le mot de passe actuel, le jeton ou la signature du lien en amont.
 */
final class MutationsDeCompteTest extends TestCase
{
    /**
     * @param list<string> $autorises chemins relatifs à `src/` autorisés à contenir l'appel
     *
     * @return list<string> chemins fautifs
     */
    private function fichiersAppelant(string $appel, array $autorises): array
    {
        $fautifs = [];
        foreach ((new Finder())->files()->in(\dirname(__DIR__, 2).'/src')->name('*.php') as $fichier) {
            $chemin = str_replace('\\', '/', $fichier->getRelativePathname());
            if (\in_array($chemin, $autorises, true)) {
                continue;
            }
            if (str_contains($fichier->getContents(), $appel)) {
                $fautifs[] = $chemin;
            }
        }

        return $fautifs;
    }

    public function testSetPasswordNEstAppeleQueParLesServicesDeMotDePasse(): void
    {
        $fautifs = $this->fichiersAppelant('->setPassword(', [
            'Entity/User.php',
            'Service/Account/PasswordChanger.php',
            'Service/UserRegistration.php',
            'Repository/UserRepository.php',
        ]);

        self::assertSame([], $fautifs, 'Le hash du mot de passe ne doit changer que via PasswordChanger, UserRegistration ou UserRepository::upgradePassword : appel de ->setPassword( trouvé dans ces fichiers.');
    }

    public function testLesAppelsAutorisesAuSetPasswordExistentBien(): void
    {
        // Garde-fou du test précédent : si la liste blanche ne correspond plus au code, elle doit être revue.
        $racine = \dirname(__DIR__, 2).'/src/';
        foreach (['Service/Account/PasswordChanger.php', 'Service/UserRegistration.php', 'Repository/UserRepository.php'] as $chemin) {
            self::assertStringContainsString('->setPassword(', (string) file_get_contents($racine.$chemin), $chemin.' devrait appeler setPassword : liste blanche obsolète ?');
        }
    }

    public function testSetVerifiedNEstAppeleQueParLesServicesDeCompte(): void
    {
        $fautifs = $this->fichiersAppelant('->setVerified(', [
            'Entity/User.php',
            'Service/Account/EmailVerifier.php',
            'Service/Account/EmailChangeService.php',
            'Service/Account/PasswordResetter.php',
        ]);

        self::assertSame([], $fautifs, 'L\'état « vérifié » ne doit changer que via EmailVerifier, EmailChangeService ou PasswordResetter : appel de ->setVerified( trouvé dans ces fichiers.');
    }

    public function testLesAppelsAutorisesAuSetVerifiedExistentBien(): void
    {
        $racine = \dirname(__DIR__, 2).'/src/';
        foreach (['Service/Account/EmailVerifier.php', 'Service/Account/EmailChangeService.php', 'Service/Account/PasswordResetter.php'] as $chemin) {
            self::assertStringContainsString('->setVerified(', (string) file_get_contents($racine.$chemin), $chemin.' devrait appeler setVerified : liste blanche obsolète ?');
        }
    }
}
