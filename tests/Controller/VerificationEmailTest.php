<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Factory\UserFactory;
use App\Tests\Support\LienEmailTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Symfony\Component\Uid\Uuid;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelper;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Vérification de l'adresse e-mail à l'inscription (ADR 0007 §6) : lien signé, renvoi, limiteur
 * `email_verification_resend` (indexé sur l'utilisateur : un utilisateur neuf par test).
 */
final class VerificationEmailTest extends WebTestCase
{
    use Factories;
    use LienEmailTestTrait;
    use ResetDatabase;

    private const string MESSAGE_INVALIDE = 'invalide ou a expiré';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function enBase(User $client): User
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(User::class, $client->getId());
    }

    private function nonVerifie(): User
    {
        return UserFactory::new()->nonVerifie()->create();
    }

    /** Lien de vérification valide, signé comme à l'inscription. */
    private function lienPour(User $client): string
    {
        $id = (string) $client->getId();
        $url = self::getContainer()->get(VerifyEmailHelperInterface::class)
            ->generateSignature('app_verify_email', $id, $client->getEmail(), ['id' => $id])->getSignedUrl();

        return $this->enChemin($url);
    }

    private function enChemin(string $url): string
    {
        return (string) parse_url($url, \PHP_URL_PATH).'?'.parse_url($url, \PHP_URL_QUERY);
    }

    /** Jeton CSRF du renvoi, lu sur le tableau de bord comme le ferait un navigateur. */
    private function jetonDeRenvoi(): string
    {
        $crawler = $this->client->request('GET', '/mon-compte');
        self::assertResponseIsSuccessful();

        return $crawler->filter('.verify-notice input[name="_token"]')->attr('value');
    }

    private function renvoyer(?string $jeton, string $retour = ''): void
    {
        $donnees = null === $jeton ? [] : ['_token' => $jeton];
        if ('' !== $retour) {
            $donnees['retour'] = $retour;
        }
        $this->client->request('POST', '/verification-email/renvoyer', $donnees);
    }

    public function testLInscriptionCreeUnCompteNonVerifieEnvoieLeLienEtAffichePourquoi(): void
    {
        $this->client->request('GET', '/inscription');
        $this->client->submitForm("S'inscrire", [
            'registration_form[email]' => 'nouveau@exemple.test',
            'registration_form[plainPassword][first]' => 'motdepasse-solide-1',
            'registration_form[plainPassword][second]' => 'motdepasse-solide-1',
        ]);

        self::assertResponseRedirects();
        $enBase = self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => 'nouveau@exemple.test']);
        self::assertInstanceOf(User::class, $enBase);
        self::assertFalse($enBase->isVerified(), 'Un compte fraîchement inscrit n\'est pas vérifié.');

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailHeaderSame($email, 'to', 'nouveau@exemple.test');
        self::assertInstanceOf(Email::class, $email);
        self::assertStringContainsString('id='.$enBase->getId(), self::lienDe($email, '/verification-email/confirmer'));

        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'lien de confirmation');
    }

    public function testLeLienDeLEmailConfirmeLeCompteSansEtreConnecte(): void
    {
        $client = $this->nonVerifie();

        $this->client->request('GET', $this->lienPour($client));

        self::assertResponseRedirects('/connexion');
        self::assertTrue($this->enBase($client)->isVerified());
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Votre adresse e-mail est confirmée');
    }

    public function testLeLienDeLEmailConfirmeLeCompteConnecteEtRenvoieVersLeCompte(): void
    {
        $client = $this->nonVerifie();
        $this->client->loginUser($client);

        $this->client->request('GET', $this->lienPour($client));

        self::assertResponseRedirects('/mon-compte');
        self::assertTrue($this->enBase($client)->isVerified());
    }

    public function testLeLienRecuParEmailApresInscriptionFonctionne(): void
    {
        $this->client->request('GET', '/inscription');
        $this->client->submitForm("S'inscrire", [
            'registration_form[email]' => 'lien@exemple.test',
            'registration_form[plainPassword][first]' => 'motdepasse-solide-1',
            'registration_form[plainPassword][second]' => 'motdepasse-solide-1',
        ]);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        $lien = self::lienDe($email, '/verification-email/confirmer');

        $this->client->request('GET', $lien);

        $enBase = self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => 'lien@exemple.test']);
        self::assertInstanceOf(User::class, $enBase);
        self::assertTrue($enBase->isVerified());
    }

    public function testUneSignatureModifieeAfficheUneErreurEtNeVerifiePas(): void
    {
        $client = $this->nonVerifie();
        $altere = preg_replace_callback('/(signature=)(.)/', static fn (array $m): string => $m[1].('X' === $m[2] ? 'Y' : 'X'), $this->lienPour($client));
        self::assertNotNull($altere);

        $this->client->request('GET', $altere);
        $this->client->followRedirect();

        self::assertSelectorTextContains('body', self::MESSAGE_INVALIDE);
        self::assertFalse($this->enBase($client)->isVerified());
    }

    public function testUnLienExpireAfficheUneErreurEtNeVerifiePas(): void
    {
        $client = $this->nonVerifie();
        $assistant = self::getContainer()->get(VerifyEmailHelperInterface::class);
        self::assertInstanceOf(VerifyEmailHelper::class, $assistant);
        $perime = clone $assistant;
        (new \ReflectionProperty(VerifyEmailHelper::class, 'lifetime'))->setValue($perime, -60);
        $id = (string) $client->getId();
        $url = $perime->generateSignature('app_verify_email', $id, $client->getEmail(), ['id' => $id])->getSignedUrl();

        $this->client->request('GET', $this->enChemin($url));
        $this->client->followRedirect();

        self::assertSelectorTextContains('body', self::MESSAGE_INVALIDE);
        self::assertFalse($this->enBase($client)->isVerified());
    }

    public function testUnIdentifiantInconnuAfficheUneErreur(): void
    {
        $client = $this->nonVerifie();
        $lien = str_replace((string) $client->getId(), (string) Uuid::v7(), $this->lienPour($client));

        $this->client->request('GET', $lien);
        $this->client->followRedirect();

        self::assertSelectorTextContains('body', self::MESSAGE_INVALIDE);
        self::assertFalse($this->enBase($client)->isVerified());
    }

    public function testUnIdentifiantNonUuidAfficheUneErreur(): void
    {
        $this->nonVerifie();

        $this->client->request('GET', '/verification-email/confirmer?id=pas-un-uuid&expires=9999999999&signature=x&token=y');
        $this->client->followRedirect();

        self::assertSelectorTextContains('body', self::MESSAGE_INVALIDE);
    }

    public function testUnLienSansParametreAfficheUneErreur(): void
    {
        $this->client->request('GET', '/verification-email/confirmer');
        $this->client->followRedirect();

        self::assertSelectorTextContains('body', self::MESSAGE_INVALIDE);
    }

    public function testLeLienDUnCompteNePeutPasVerifierUnAutreCompte(): void
    {
        $victime = $this->nonVerifie();
        $autre = $this->nonVerifie();
        // Identifiant de la victime avec la signature et le jeton de l'autre compte.
        $lien = str_replace((string) $autre->getId(), (string) $victime->getId(), $this->lienPour($autre));

        $this->client->request('GET', $lien);

        self::assertFalse($this->enBase($victime)->isVerified());
        self::assertFalse($this->enBase($autre)->isVerified());
    }

    public function testLeLienDevientCaducApresUnChangementDAdresse(): void
    {
        $client = $this->nonVerifie();
        $lien = $this->lienPour($client);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $client->setEmail('autre.adresse@exemple.test');
        $em->flush();

        $this->client->request('GET', $lien);
        $this->client->followRedirect();

        self::assertSelectorTextContains('body', self::MESSAGE_INVALIDE);
        self::assertFalse($this->enBase($client)->isVerified(), 'Le lien lié à l\'ancienne adresse ne doit plus valider le compte.');
    }

    public function testLeRenvoiSansJetonCsrfValideDonne403(): void
    {
        $client = $this->nonVerifie();
        $this->client->loginUser($client);

        $this->renvoyer(null);
        self::assertResponseStatusCodeSame(403);

        $this->renvoyer('jeton-invalide');
        self::assertResponseStatusCodeSame(403);
        self::assertEmailCount(0);
    }

    public function testLeRenvoiExigeUneConnexion(): void
    {
        $this->client->request('POST', '/verification-email/renvoyer', ['_token' => 'x']);

        self::assertResponseRedirects('/connexion');
    }

    public function testLeRenvoiEnvoieUnNouveauLienEtRedirigeVersLeCompte(): void
    {
        $client = $this->nonVerifie();
        $this->client->loginUser($client);
        $jeton = $this->jetonDeRenvoi();

        $this->renvoyer($jeton);

        self::assertResponseRedirects('/mon-compte');
        self::assertEmailCount(1);
        self::assertEmailHeaderSame(self::getMailerMessage(), 'to', $client->getEmail());
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'nouveau lien de confirmation');
    }

    public function testLeRenvoiDUnCompteDejaVerifieDonneUneInformationSansEmail(): void
    {
        $client = $this->nonVerifie();
        $this->client->loginUser($client);
        $jeton = $this->jetonDeRenvoi();
        // Le compte est confirmé entre l'affichage de la page et le renvoi (lien ouvert dans un autre onglet).
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('UPDATE user SET is_verified = 1');

        $this->renvoyer($jeton);

        self::assertResponseRedirects('/mon-compte');
        self::assertEmailCount(0);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'déjà confirmée');
    }

    public function testLaQuatriemeDemandeDeRenvoiEstLimiteeAvecUnAvertissement(): void
    {
        $client = $this->nonVerifie();
        $this->client->loginUser($client);
        $jeton = $this->jetonDeRenvoi();

        for ($i = 1; $i <= 3; ++$i) {
            $this->renvoyer($jeton);
            self::assertEmailCount(1, null, 'Renvoi '.$i.' : un email attendu.');
        }
        $this->renvoyer($jeton);

        self::assertResponseRedirects('/mon-compte');
        self::assertEmailCount(0, null, 'Le 4e renvoi ne doit plus envoyer d\'email.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Trop de demandes');
    }

    public function testLeRetourCommandeRedirigeVersLaPageDeCommandeEtToutAutreRetourVersLeCompte(): void
    {
        $client = $this->nonVerifie();
        $this->client->loginUser($client);
        $jeton = $this->jetonDeRenvoi();

        $this->renvoyer($jeton, 'commande');
        self::assertResponseRedirects('/commande');

        $this->renvoyer($jeton, 'https://evil.example/');
        self::assertResponseRedirects('/mon-compte', null, 'Une valeur hors liste blanche ne doit jamais servir de destination.');

        $this->renvoyer($jeton, 'app_checkout');
        self::assertResponseRedirects('/mon-compte');
    }

    public function testUnCompteNonVerifiePeutSeConnecterEtAccederAuCompte(): void
    {
        $client = $this->nonVerifie();

        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['_username' => $client->getEmail(), '_password' => UserFactory::MOT_DE_PASSE_DEMO]);
        self::assertResponseRedirects();
        $this->client->request('GET', '/mon-compte');

        self::assertResponseIsSuccessful('Un compte non vérifié doit pouvoir se connecter.');
        self::assertSelectorExists('.verify-notice', 'Le bandeau de confirmation doit s\'afficher sur le compte.');
    }

    public function testUnCompteVerifieNAPasDeBandeauDeConfirmation(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/mon-compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.verify-notice');
    }
}
