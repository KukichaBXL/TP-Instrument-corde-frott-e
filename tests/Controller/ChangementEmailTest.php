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
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelper;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Changement d'adresse e-mail du client connecté (ADR 0007 §4) : demande avec mot de passe actuel,
 * puis confirmation par lien signé envoyé à la nouvelle adresse. Un utilisateur neuf par test
 * (le limiteur `account_credentials` est indexé sur l'utilisateur et persiste entre les exécutions).
 */
final class ChangementEmailTest extends WebTestCase
{
    use Factories;
    use LienEmailTestTrait;
    use ResetDatabase;

    private const string MESSAGE_NEUTRE = 'Si cette adresse est disponible, un lien de confirmation vient de lui être envoyé.';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function demander(string $nouvelle, string $motDePasse = UserFactory::MOT_DE_PASSE_DEMO): void
    {
        $this->client->request('GET', '/mon-compte/email');
        $this->client->submitForm('Envoyer le lien de confirmation', [
            'email_change_form[newEmail]' => $nouvelle,
            'email_change_form[currentPassword]' => $motDePasse,
        ]);
    }

    private function connecte(?User $client = null): User
    {
        $client ??= UserFactory::createOne();
        $this->client->loginUser($client);

        return $client;
    }

    private function enBase(User $client): User
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(User::class, $client->getId());
    }

    /** Demande le changement et renvoie le chemin du lien de confirmation reçu. */
    private function lienDeConfirmation(string $nouvelle): string
    {
        $this->demander($nouvelle);
        self::assertResponseRedirects('/mon-compte/email');
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);

        return self::lienDe($email, '/mon-compte/email/confirmer');
    }

    public function testUnAnonymeEstRedirigeVersLaConnexion(): void
    {
        $this->client->request('GET', '/mon-compte/email');

        self::assertResponseRedirects('/connexion');
    }

    public function testUnMotDePasseActuelFauxDonne422SansRienChanger(): void
    {
        $moi = $this->connecte();

        $this->demander('nouvelle@exemple.test', 'mauvais-mot-de-passe');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Le mot de passe actuel est incorrect.');
        self::assertNull($this->enBase($moi)->getPendingEmail());
        self::assertEmailCount(0);
    }

    public function testUneAdresseInvalideDonne422(): void
    {
        $moi = $this->connecte();

        $this->demander('pas-un-email');

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->enBase($moi)->getPendingEmail());
        self::assertEmailCount(0);
    }

    public function testUneAdresseLibreEnregistreLAdresseEnAttenteEtEnvoieLeLienALaNouvelleAdresse(): void
    {
        $moi = $this->connecte();

        $this->demander('Nouvelle@Exemple.TEST');

        self::assertResponseRedirects('/mon-compte/email');
        $enBase = $this->enBase($moi);
        self::assertSame('nouvelle@exemple.test', $enBase->getPendingEmail(), 'L\'adresse en attente doit être normalisée en minuscules.');
        self::assertSame($moi->getEmail(), $enBase->getEmail(), 'L\'adresse du compte ne change qu\'à la confirmation.');
        self::assertEmailCount(1);
        self::assertEmailHeaderSame(self::getMailerMessage(), 'to', 'nouvelle@exemple.test');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', self::MESSAGE_NEUTRE);
    }

    public function testUneAdresseDejaPriseDonneLeMemeMessageSansEmailNiAdresseEnAttente(): void
    {
        UserFactory::createOne(['email' => 'prise@exemple.test']);
        $moi = $this->connecte();

        $this->demander('prise@exemple.test');

        self::assertResponseRedirects('/mon-compte/email', null, 'Même redirection que pour une adresse libre (anti-énumération).');
        self::assertEmailCount(0);
        self::assertNull($this->enBase($moi)->getPendingEmail(), 'Aucune adresse en attente pour une adresse prise.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', self::MESSAGE_NEUTRE);
    }

    public function testUneAdresseDejaPriseEnAutreCasseEstTraiteeCommePrise(): void
    {
        UserFactory::createOne(['email' => 'prise@exemple.test']);
        $moi = $this->connecte();

        $this->demander('PRISE@Exemple.test');

        self::assertResponseRedirects('/mon-compte/email');
        self::assertEmailCount(0);
        self::assertNull($this->enBase($moi)->getPendingEmail());
    }

    public function testLaSixiemeSoumissionEstLimiteeEn429EtLeLimiteurEstPartageAvecLeMotDePasse(): void
    {
        $moi = $this->connecte();

        // 3 soumissions sur la page du mot de passe + 2 sur celle de l'e-mail = 5 du même compteur.
        for ($i = 1; $i <= 3; ++$i) {
            $this->client->request('GET', '/mon-compte/mot-de-passe');
            $this->client->submitForm('Modifier le mot de passe', [
                'password_change_form[currentPassword]' => 'mauvais-mot-de-passe',
                'password_change_form[newPassword][first]' => 'Quatuor-a-cordes-2026',
                'password_change_form[newPassword][second]' => 'Quatuor-a-cordes-2026',
            ]);
            self::assertResponseStatusCodeSame(422, 'Soumission '.$i.' : encore acceptée.');
        }
        for ($i = 4; $i <= 5; ++$i) {
            $this->demander('nouvelle@exemple.test', 'mauvais-mot-de-passe');
            self::assertResponseStatusCodeSame(422, 'Soumission '.$i.' : encore acceptée.');
        }

        // Même avec des données correctes, la 6e soumission est bloquée.
        $this->demander('nouvelle@exemple.test');

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('main', 'Trop de tentatives');
        self::assertNull($this->enBase($moi)->getPendingEmail());
        self::assertEmailCount(0);
    }

    public function testLeLimiteurDeLEmailEstPropreAChaqueUtilisateur(): void
    {
        $this->connecte();
        for ($i = 1; $i <= 6; ++$i) {
            $this->demander('nouvelle@exemple.test', 'mauvais-mot-de-passe');
        }
        self::assertResponseStatusCodeSame(429);

        $this->connecte(UserFactory::createOne());
        $this->demander('nouvelle@exemple.test', 'mauvais-mot-de-passe');

        self::assertResponseStatusCodeSame(422, 'Un autre utilisateur ne doit pas être limité.');
    }

    public function testLaConfirmationBasculeLAdresseVideLAttenteVerifieEtNotifieLAncienneAdresse(): void
    {
        $moi = $this->connecte(UserFactory::new()->nonVerifie()->create());
        $ancienne = $moi->getEmail();
        $lien = $this->lienDeConfirmation('nouvelle@exemple.test');

        $this->client->request('GET', $lien);

        self::assertResponseRedirects('/mon-compte');
        $enBase = $this->enBase($moi);
        self::assertSame('nouvelle@exemple.test', $enBase->getEmail());
        self::assertNull($enBase->getPendingEmail());
        self::assertTrue($enBase->isVerified(), 'La confirmation par lien prouve la maîtrise de la nouvelle boîte mail.');
        self::assertEmailCount(1);
        $notification = self::getMailerMessage();
        self::assertEmailHeaderSame($notification, 'to', $ancienne);
        self::assertEmailTextBodyContains($notification, 'nouvelle@exemple.test');

        // La session reste connectée malgré le changement d'identifiant de connexion.
        $this->client->followRedirect();
        self::assertResponseIsSuccessful('Le client doit rester connecté après le changement d\'adresse.');
        self::assertSelectorTextContains('body', 'Votre adresse e-mail a été modifiée.');
    }

    public function testLaNouvelleAdressePermetDeSeConnecter(): void
    {
        $moi = $this->connecte();
        $this->client->request('GET', $this->lienDeConfirmation('nouvelle@exemple.test'));
        self::assertResponseRedirects('/mon-compte');

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['_username' => 'nouvelle@exemple.test', '_password' => UserFactory::MOT_DE_PASSE_DEMO]);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorExists('.logout-form');
        self::assertNotSame($moi->getEmail(), $this->enBase($moi)->getEmail());
    }

    public function testLeRejeuDuLienEstInvalide(): void
    {
        $moi = $this->connecte();
        $lien = $this->lienDeConfirmation('nouvelle@exemple.test');
        $this->client->request('GET', $lien);
        self::assertResponseRedirects('/mon-compte');

        $this->client->request('GET', $lien);

        self::assertResponseRedirects('/mon-compte');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'invalide, expiré ou déjà utilisé');
        self::assertSame('nouvelle@exemple.test', $this->enBase($moi)->getEmail());
    }

    public function testUnLienRemplaceParUneDemandePlusRecenteEstInvalide(): void
    {
        $moi = $this->connecte();
        $premier = $this->lienDeConfirmation('premiere@exemple.test');
        $second = $this->lienDeConfirmation('seconde@exemple.test');

        $this->client->request('GET', $premier);

        self::assertResponseRedirects('/mon-compte');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'invalide, expiré ou déjà utilisé');
        $enBase = $this->enBase($moi);
        self::assertSame($moi->getEmail(), $enBase->getEmail(), 'Le lien remplacé ne doit rien changer.');
        self::assertSame('seconde@exemple.test', $enBase->getPendingEmail());

        $this->client->request('GET', $second);
        self::assertSame('seconde@exemple.test', $this->enBase($moi)->getEmail(), 'Le lien le plus récent doit fonctionner.');
    }

    public function testUneSignatureModifieeEstInvalide(): void
    {
        $moi = $this->connecte();
        $lien = $this->lienDeConfirmation('nouvelle@exemple.test');
        $altere = preg_replace_callback('/(signature=)(.)/', static fn (array $m): string => $m[1].('X' === $m[2] ? 'Y' : 'X'), $lien);
        self::assertNotSame($lien, $altere, 'Contrôle : le lien doit contenir une signature à altérer.');

        $this->client->request('GET', (string) $altere);

        self::assertResponseRedirects('/mon-compte');
        $enBase = $this->enBase($moi);
        self::assertSame($moi->getEmail(), $enBase->getEmail());
        self::assertSame('nouvelle@exemple.test', $enBase->getPendingEmail(), 'Un lien refusé ne doit pas effacer la demande.');
    }

    public function testUnLienSansParametreEstInvalide(): void
    {
        $moi = $this->connecte();
        $this->lienDeConfirmation('nouvelle@exemple.test');

        $this->client->request('GET', '/mon-compte/email/confirmer');

        self::assertResponseRedirects('/mon-compte');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'invalide, expiré ou déjà utilisé');
        self::assertSame($moi->getEmail(), $this->enBase($moi)->getEmail());
    }

    public function testUnLienExpireEstInvalide(): void
    {
        $moi = $this->connecte();
        $this->demander('nouvelle@exemple.test');
        self::assertResponseRedirects('/mon-compte/email');

        // Lien correctement signé mais dont l'échéance est passée (copie de l'assistant avec une durée négative).
        $assistant = self::getContainer()->get(VerifyEmailHelperInterface::class);
        self::assertInstanceOf(VerifyEmailHelper::class, $assistant);
        $perime = clone $assistant;
        (new \ReflectionProperty(VerifyEmailHelper::class, 'lifetime'))->setValue($perime, -60);
        $url = $perime->generateSignature('app_account_email_confirm', (string) $moi->getId(), 'nouvelle@exemple.test')->getSignedUrl();

        $this->client->request('GET', (string) parse_url($url, \PHP_URL_PATH).'?'.parse_url($url, \PHP_URL_QUERY));

        self::assertResponseRedirects('/mon-compte');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'invalide, expiré ou déjà utilisé');
        self::assertSame($moi->getEmail(), $this->enBase($moi)->getEmail());
    }

    public function testUnLienOuvertParUnAutreUtilisateurConnecteEstInvalide(): void
    {
        $moi = $this->connecte();
        $lien = $this->lienDeConfirmation('nouvelle@exemple.test');
        $autre = UserFactory::createOne();

        $this->client->loginUser($autre);
        $this->client->request('GET', $lien);

        self::assertResponseRedirects('/mon-compte');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'invalide, expiré ou déjà utilisé');
        self::assertSame($autre->getEmail(), $this->enBase($autre)->getEmail(), 'Le compte de l\'autre utilisateur ne doit pas changer.');
        $proprietaire = $this->enBase($moi);
        self::assertSame($moi->getEmail(), $proprietaire->getEmail());
        self::assertSame('nouvelle@exemple.test', $proprietaire->getPendingEmail(), 'La demande du propriétaire reste intacte.');
    }

    public function testUnAnonymeOuvrantLeLienEstRedirigeVersLaConnexion(): void
    {
        $moi = $this->connecte();
        $lien = $this->lienDeConfirmation('nouvelle@exemple.test');

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $lien);

        self::assertResponseRedirects('/connexion');
        self::assertSame($moi->getEmail(), $this->enBase($moi)->getEmail());
    }

    public function testUneAdressePriseEntreTempsEstRefuseeEtEffaceLAdresseEnAttente(): void
    {
        $moi = $this->connecte();
        $lien = $this->lienDeConfirmation('convoitee@exemple.test');
        UserFactory::createOne(['email' => 'convoitee@exemple.test']);

        $this->client->request('GET', $lien);

        self::assertResponseRedirects('/mon-compte');
        $enBase = $this->enBase($moi);
        self::assertSame($moi->getEmail(), $enBase->getEmail());
        self::assertNull($enBase->getPendingEmail(), 'L\'adresse en attente doit être effacée.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'déjà utilisée par un autre compte');
        self::assertEmailCount(0, null, 'Aucune notification de changement ne doit partir.');
    }
}
