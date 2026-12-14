<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Changement de mot de passe du client connecté (limiteur account_credentials : 5 soumissions / 15 min / utilisateur).
 * Chaque test crée son propre utilisateur (UUID neuf) : le limiteur, indexé sur l'utilisateur, n'est jamais partagé.
 */
final class AccountSecurityControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const string NOUVEAU = 'Quatuor-a-cordes-2026';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function soumettre(string $actuel, string $nouveau, ?string $confirmation = null): void
    {
        $this->client->submitForm('Modifier le mot de passe', [
            'password_change_form[currentPassword]' => $actuel,
            'password_change_form[newPassword][first]' => $nouveau,
            'password_change_form[newPassword][second]' => $confirmation ?? $nouveau,
        ]);
    }

    private function utilisateurEnBase(User $client): User
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(User::class, $client->getId());
    }

    private function motDePasseValide(User $client, string $motDePasse): bool
    {
        return self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($this->utilisateurEnBase($client), $motDePasse);
    }

    private function connecte(): User
    {
        $moi = UserFactory::createOne();
        $this->client->loginUser($moi);
        $this->client->request('GET', '/mon-compte/mot-de-passe');
        self::assertResponseIsSuccessful();

        return $moi;
    }

    public function testUnAnonymeEstRedirigeVersLaConnexion(): void
    {
        $this->client->request('GET', '/mon-compte/mot-de-passe');

        self::assertResponseRedirects('/connexion');
    }

    public function testUnMotDePasseActuelFauxDonne422EtNeChangeRien(): void
    {
        $moi = $this->connecte();

        $this->soumettre('mauvais-mot-de-passe', self::NOUVEAU);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Le mot de passe actuel est incorrect.');
        self::assertTrue($this->motDePasseValide($moi, UserFactory::MOT_DE_PASSE_DEMO), "L'ancien mot de passe doit rester valable.");
        self::assertEmailCount(0);
    }

    public function testUnNouveauMotDePasseFaibleDonne422(): void
    {
        $moi = $this->connecte();

        $this->soumettre(UserFactory::MOT_DE_PASSE_DEMO, 'abcdefghijkl');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'au moins un chiffre');
        self::assertTrue($this->motDePasseValide($moi, UserFactory::MOT_DE_PASSE_DEMO));
        self::assertEmailCount(0);
    }

    public function testUnNouveauMotDePasseTropCourtDonne422(): void
    {
        $moi = $this->connecte();

        $this->soumettre(UserFactory::MOT_DE_PASSE_DEMO, 'court');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'au moins 8 caractères');
        self::assertTrue($this->motDePasseValide($moi, UserFactory::MOT_DE_PASSE_DEMO));
    }

    public function testUneConfirmationDifferenteDonne422(): void
    {
        $moi = $this->connecte();

        $this->soumettre(UserFactory::MOT_DE_PASSE_DEMO, self::NOUVEAU, 'Autre-phrase-de-passe-2026');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'identiques');
        self::assertTrue($this->motDePasseValide($moi, UserFactory::MOT_DE_PASSE_DEMO));
    }

    public function testUnChangementReussiModifieLeHashEtNotifieParEmailSansMotDePasseEnClair(): void
    {
        $moi = $this->connecte();
        $ancienHash = $moi->getPassword();

        $this->soumettre(UserFactory::MOT_DE_PASSE_DEMO, self::NOUVEAU);

        self::assertResponseRedirects('/mon-compte');
        $enBase = $this->utilisateurEnBase($moi);
        self::assertNotSame($ancienHash, $enBase->getPassword(), 'Le hash doit changer.');
        self::assertNotSame(self::NOUVEAU, $enBase->getPassword(), 'Jamais de mot de passe en clair en base.');
        self::assertTrue($this->motDePasseValide($moi, self::NOUVEAU));
        self::assertFalse($this->motDePasseValide($moi, UserFactory::MOT_DE_PASSE_DEMO), "L'ancien mot de passe ne doit plus fonctionner.");

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailHeaderSame($email, 'to', $moi->getEmail());
        foreach ([self::NOUVEAU, UserFactory::MOT_DE_PASSE_DEMO] as $secret) {
            self::assertEmailTextBodyNotContains($email, $secret);
            self::assertEmailHtmlBodyNotContains($email, $secret);
        }

        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Votre mot de passe a été modifié.');
    }

    public function testLaSixiemeSoumissionEstLimiteeEn429(): void
    {
        $moi = $this->connecte();

        for ($i = 1; $i <= 5; ++$i) {
            $this->soumettre('mauvais-mot-de-passe', self::NOUVEAU);
            self::assertResponseStatusCodeSame(422, 'Soumission '.$i.' : encore acceptée par le limiteur.');
        }
        // Même avec des données correctes, la 6e soumission est bloquée.
        $this->soumettre(UserFactory::MOT_DE_PASSE_DEMO, self::NOUVEAU);

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('main', 'Trop de tentatives');
        self::assertTrue($this->motDePasseValide($moi, UserFactory::MOT_DE_PASSE_DEMO), 'Aucun changement ne doit passer une fois limité.');
        self::assertEmailCount(0);
    }

    public function testLeLimiteurEstPropreAChaqueUtilisateur(): void
    {
        $this->connecte();
        for ($i = 1; $i <= 6; ++$i) {
            $this->soumettre('mauvais-mot-de-passe', self::NOUVEAU);
        }
        self::assertResponseStatusCodeSame(429);

        $autre = UserFactory::createOne();
        $this->client->loginUser($autre);
        $this->client->request('GET', '/mon-compte/mot-de-passe');
        $this->soumettre('mauvais-mot-de-passe', self::NOUVEAU);

        self::assertResponseStatusCodeSame(422, "Un autre utilisateur ne doit pas être limité par les tentatives d'autrui.");
    }

    public function testUneSimpleConsultationNeConsommePasLeLimiteur(): void
    {
        $this->connecte();
        for ($i = 0; $i < 8; ++$i) {
            $this->client->request('GET', '/mon-compte/mot-de-passe');
            self::assertResponseIsSuccessful();
        }
    }

    /**
     * Hypothèse de l'ADR 0007 : les autres sessions sont fermées après le changement de mot de passe
     * (le jeton de sécurité est rafraîchi à partir de la base et le hash a changé).
     */
    public function testLesAutresSessionsSontDeconnecteesApresLeChangementEtLaSessionCouranteReste(): void
    {
        $moi = UserFactory::createOne();

        // Session A : connectée, puis mise de côté.
        $this->client->loginUser($moi);
        $this->client->request('GET', '/mon-compte');
        self::assertResponseIsSuccessful();
        $cookieA = $this->client->getCookieJar()->get('MOCKSESSID');
        self::assertNotNull($cookieA);
        $valeurA = $cookieA->getValue();

        // Contrôle : avant le changement, la session A restaurée est bien acceptée (le refus final vient donc du mot de passe).
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set(new Cookie('MOCKSESSID', $valeurA));
        $this->client->request('GET', '/mon-compte');
        self::assertResponseIsSuccessful('Contrôle : la session A doit être valide avant le changement.');

        // Session B : nouvelle connexion, changement du mot de passe.
        $this->client->getCookieJar()->clear();
        $this->client->loginUser($moi);
        $this->client->request('GET', '/mon-compte/mot-de-passe');
        $this->soumettre(UserFactory::MOT_DE_PASSE_DEMO, self::NOUVEAU);
        self::assertResponseRedirects('/mon-compte');

        // La session B reste connectée.
        $this->client->request('GET', '/mon-compte');
        self::assertResponseIsSuccessful('La session qui a changé le mot de passe doit rester connectée.');

        // La session A est refusée.
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set(new Cookie('MOCKSESSID', $valeurA));
        $this->client->request('GET', '/mon-compte');
        self::assertResponseRedirects('/connexion', null, 'Les autres sessions doivent être fermées après le changement de mot de passe.');
    }
}
