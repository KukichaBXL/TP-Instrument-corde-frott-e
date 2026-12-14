<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\ResetPasswordRequest;
use App\Entity\User;
use App\Factory\UserFactory;
use App\Tests\Support\LienEmailTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Mot de passe oublié (ADR 0007 §5). Le limiteur `password_reset_request` est indexé sur l'IP et persiste entre
 * les exécutions (cache de test) : chaque test utilise donc une adresse IP aléatoire.
 */
final class ResetPasswordControllerTest extends WebTestCase
{
    use Factories;
    use LienEmailTestTrait;
    use ResetDatabase;

    private const string NOUVEAU = 'Quatuor-a-cordes-2026';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->setServerParameter('REMOTE_ADDR', \sprintf('10.%d.%d.%d', random_int(1, 254), random_int(1, 254), random_int(1, 254)));
    }

    private function demander(string $email): void
    {
        $this->client->request('GET', '/mot-de-passe-oublie');
        $this->client->submitForm('Envoyer le lien', ['forgot_password_form[email]' => $email]);
    }

    /** Demande un lien pour le compte et renvoie le chemin du lien reçu par email. */
    private function lienDeReinitialisation(User $client): string
    {
        $this->demander($client->getEmail());
        self::assertResponseRedirects('/mot-de-passe-oublie/email-envoye');
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);

        return self::lienDe($email, '/reinitialiser-mot-de-passe/');
    }

    private function choisir(string $nouveau, ?string $confirmation = null): void
    {
        $this->client->submitForm('Enregistrer le mot de passe', [
            'reset_password_form[newPassword][first]' => $nouveau,
            'reset_password_form[newPassword][second]' => $confirmation ?? $nouveau,
        ]);
    }

    private function em(): EntityManagerInterface
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em;
    }

    private function nombreDeDemandes(): int
    {
        return $this->em()->getRepository(ResetPasswordRequest::class)->count([]);
    }

    private function motDePasseValide(User $client, string $motDePasse): bool
    {
        $enBase = $this->em()->find(User::class, $client->getId());

        return self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($enBase, $motDePasse);
    }

    public function testLaPageDeConnexionProposeLeLienMotDePasseOublie(): void
    {
        $crawler = $this->client->request('GET', '/connexion');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('a[href="/mot-de-passe-oublie"]'), 'Le lien « Mot de passe oublié ? » est attendu.');
        self::assertSelectorTextContains('a[href="/mot-de-passe-oublie"]', 'Mot de passe oublié ?');
    }

    public function testUnCompteExistantRecoitUnEmailEtEstRedirigeVersLaPageEmailEnvoye(): void
    {
        $client = UserFactory::createOne();

        $this->demander($client->getEmail());

        self::assertResponseRedirects('/mot-de-passe-oublie/email-envoye');
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailHeaderSame($email, 'to', $client->getEmail());
        self::assertSame(1, $this->nombreDeDemandes(), 'Une demande de réinitialisation doit être enregistrée.');
    }

    public function testUnCompteInconnuDonneLaMemeRedirectionSansEmail(): void
    {
        $this->demander('inconnu@exemple.test');

        self::assertResponseRedirects('/mot-de-passe-oublie/email-envoye', null, 'Même redirection que pour un compte existant (anti-énumération).');
        self::assertEmailCount(0);
        self::assertSame(0, $this->nombreDeDemandes(), 'Aucune demande ne doit être enregistrée pour un compte inconnu.');
    }

    public function testLaCasseDeLAdresseSaisieNEmpecchePasLaDemande(): void
    {
        $client = UserFactory::createOne(['email' => 'maj.client@exemple.test']);

        $this->demander('  MAJ.Client@Exemple.TEST ');

        self::assertResponseRedirects('/mot-de-passe-oublie/email-envoye');
        self::assertEmailCount(1);
        self::assertEmailHeaderSame(self::getMailerMessage(), 'to', $client->getEmail());
    }

    public function testUneAdresseInvalideDonne422SansEmail(): void
    {
        $this->demander('pas-un-email');

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
    }

    public function testUneSecondeDemandeDuMemeCompteDansLes15MinutesNEnvoiePasDeSecondEmail(): void
    {
        $client = UserFactory::createOne();
        $this->demander($client->getEmail());
        self::assertEmailCount(1);

        $this->demander($client->getEmail());

        self::assertResponseRedirects('/mot-de-passe-oublie/email-envoye', null, 'Même redirection : le refus ne doit pas être visible.');
        self::assertEmailCount(0, null, 'Aucun second email dans les 15 minutes.');
        self::assertSame(1, $this->nombreDeDemandes(), 'Une seule demande doit exister.');
    }

    public function testLaQuatriemeDemandeDeLaMemeIpEstLimiteeEn429(): void
    {
        for ($i = 1; $i <= 3; ++$i) {
            $this->demander('inconnu'.$i.'@exemple.test');
            self::assertResponseRedirects('/mot-de-passe-oublie/email-envoye', null, 'Demande '.$i.' : encore acceptée par le limiteur.');
        }
        $client = UserFactory::createOne();

        $this->demander($client->getEmail());

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('main', 'Trop de demandes');
        self::assertEmailCount(0);
        self::assertSame(0, $this->nombreDeDemandes(), 'Aucune demande ne doit être traitée une fois limité.');
    }

    public function testUneSimpleConsultationDeLaPageNeConsommePasLeLimiteur(): void
    {
        for ($i = 0; $i < 6; ++$i) {
            $this->client->request('GET', '/mot-de-passe-oublie');
            self::assertResponseIsSuccessful();
        }
    }

    public function testLeJetonDeLUrlEstRangeEnSessionPuisLUrlEstRechargeeSansLui(): void
    {
        $lien = $this->lienDeReinitialisation(UserFactory::createOne());

        $this->client->request('GET', $lien);

        self::assertResponseRedirects('/reinitialiser-mot-de-passe', null, 'Le jeton ne doit plus figurer dans l\'URL après le premier chargement.');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[name="reset_password_form"]');
    }

    public function testSansJetonEnSessionLaPageDeChoixDuMotDePasseDonne404(): void
    {
        $this->client->request('GET', '/reinitialiser-mot-de-passe');

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnJetonInvalideRedirigeVersLaDemandeAvecUnMessage(): void
    {
        $this->client->request('GET', '/reinitialiser-mot-de-passe/jeton-completement-invalide');
        self::assertResponseRedirects('/reinitialiser-mot-de-passe');

        $this->client->followRedirect();

        self::assertResponseRedirects('/mot-de-passe-oublie');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'invalide ou a expiré');
        // Le jeton est retiré de la session : un rechargement ne retrouve plus rien.
        $this->client->request('GET', '/reinitialiser-mot-de-passe');
        self::assertResponseStatusCodeSame(404);
    }

    public function testUnJetonExpireRedirigeVersLaDemandeAvecUnMessage(): void
    {
        $client = UserFactory::createOne();
        $lien = $this->lienDeReinitialisation($client);
        $this->em()->getConnection()->executeStatement('UPDATE reset_password_request SET expires_at = ?', ['2020-01-01 00:00:00']);

        $this->client->request('GET', $lien);
        $this->client->followRedirect();

        self::assertResponseRedirects('/mot-de-passe-oublie');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'invalide ou a expiré');
        self::assertTrue($this->motDePasseValide($client, UserFactory::MOT_DE_PASSE_DEMO), 'Le mot de passe ne doit pas changer.');
    }

    public function testUnMotDePasseFaibleDonne422EtLeLienResteUtilisable(): void
    {
        $client = UserFactory::createOne();
        $lien = $this->lienDeReinitialisation($client);
        $this->client->request('GET', $lien);
        $this->client->followRedirect();

        $this->choisir('abcdefghijkl');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'au moins un chiffre');
        self::assertTrue($this->motDePasseValide($client, UserFactory::MOT_DE_PASSE_DEMO));
        self::assertEmailCount(0);

        $this->choisir(self::NOUVEAU);
        self::assertResponseRedirects('/connexion', null, 'Après une saisie refusée, le même lien doit rester utilisable.');
    }

    public function testUneConfirmationDifferenteDonne422(): void
    {
        $client = UserFactory::createOne();
        $this->client->request('GET', $this->lienDeReinitialisation($client));
        $this->client->followRedirect();

        $this->choisir(self::NOUVEAU, 'Autre-phrase-de-passe-2026');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'identiques');
        self::assertTrue($this->motDePasseValide($client, UserFactory::MOT_DE_PASSE_DEMO));
    }

    public function testUneReinitialisationReussieChangeLeHashSupprimeLesDemandesPrevientEtVerifieLeCompte(): void
    {
        $client = UserFactory::new()->nonVerifie()->create();
        $ancienHash = $client->getPassword();
        $lien = $this->lienDeReinitialisation($client);
        $this->client->request('GET', $lien);
        $this->client->followRedirect();

        $this->choisir(self::NOUVEAU);

        self::assertResponseRedirects('/connexion');
        $enBase = $this->em()->find(User::class, $client->getId());
        self::assertNotSame($ancienHash, $enBase->getPassword(), 'Le hash doit changer.');
        self::assertNotSame(self::NOUVEAU, $enBase->getPassword(), 'Jamais de mot de passe en clair en base.');
        self::assertTrue($this->motDePasseValide($client, self::NOUVEAU));
        self::assertFalse($this->motDePasseValide($client, UserFactory::MOT_DE_PASSE_DEMO), 'L\'ancien mot de passe ne doit plus fonctionner.');
        self::assertSame(0, $this->nombreDeDemandes(), 'Toutes les demandes de l\'utilisateur doivent être supprimées.');
        self::assertTrue($enBase->isVerified(), 'Recevoir le lien prouve la maîtrise de la boîte mail : le compte devient vérifié.');

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailHeaderSame($email, 'to', $client->getEmail());
        self::assertEmailHeaderSame($email, 'subject', 'Votre mot de passe a été modifié');
        self::assertEmailTextBodyNotContains($email, self::NOUVEAU);

        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Votre mot de passe a été réinitialisé');
    }

    public function testLeNouveauMotDePassePermetDeSeConnecter(): void
    {
        $client = UserFactory::createOne();
        $this->client->request('GET', $this->lienDeReinitialisation($client));
        $this->client->followRedirect();
        $this->choisir(self::NOUVEAU);

        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['_username' => $client->getEmail(), '_password' => self::NOUVEAU]);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorExists('.logout-form', 'La connexion avec le nouveau mot de passe doit réussir.');
    }

    public function testLeJetonNEstPasRejouableApresUneReinitialisation(): void
    {
        $client = UserFactory::createOne();
        $lien = $this->lienDeReinitialisation($client);
        $this->client->request('GET', $lien);
        $this->client->followRedirect();
        $this->choisir(self::NOUVEAU);
        self::assertResponseRedirects('/connexion');

        // Rejeu du même lien (même navigateur, puis navigateur neuf).
        for ($essai = 1; $essai <= 2; ++$essai) {
            $this->client->request('GET', $lien);
            $this->client->followRedirect();
            self::assertResponseRedirects('/mot-de-passe-oublie', null, 'Un lien déjà utilisé doit être refusé (essai '.$essai.').');
            $this->client->getCookieJar()->clear();
        }
        self::assertTrue($this->motDePasseValide($client, self::NOUVEAU), 'Le mot de passe choisi ne doit pas être écrasé par un rejeu.');
    }

    public function testLeChangementDeMotDePasseDuCompteInvalideUnLienDeReinitialisationEnCours(): void
    {
        $client = UserFactory::createOne();
        $lien = $this->lienDeReinitialisation($client);
        self::assertSame(1, $this->nombreDeDemandes());

        $this->client->loginUser($client);
        $this->client->request('GET', '/mon-compte/mot-de-passe');
        $this->client->submitForm('Modifier le mot de passe', [
            'password_change_form[currentPassword]' => UserFactory::MOT_DE_PASSE_DEMO,
            'password_change_form[newPassword][first]' => self::NOUVEAU,
            'password_change_form[newPassword][second]' => self::NOUVEAU,
        ]);
        self::assertResponseRedirects('/mon-compte');

        self::assertSame(0, $this->nombreDeDemandes(), 'Les demandes en cours doivent être supprimées.');
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $lien);
        $this->client->followRedirect();
        self::assertResponseRedirects('/mot-de-passe-oublie', null, 'L\'ancien lien ne doit plus fonctionner.');
    }
}
