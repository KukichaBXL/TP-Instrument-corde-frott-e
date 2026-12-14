<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\ContactRequest;
use App\Enum\ContactRequestStatus;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ContactControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const IP = '203.0.113.7';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient([], ['REMOTE_ADDR' => self::IP]);
        // Isolation : le compteur vit dans le cache, on le remet à zéro pour chaque test.
        self::getContainer()->get('limiter.contact_form')->create(self::IP)->reset();
    }

    /** @param array<string, string> $surcharge */
    private function soumettre(array $surcharge = []): void
    {
        $this->client->request('GET', '/contact');
        $this->client->submitForm('Envoyer le message', $surcharge + [
            'contact_form[name]' => 'Camille Durand',
            'contact_form[email]' => 'camille@client.test',
            'contact_form[subject]' => 'Expertise',
            'contact_form[message]' => 'Je souhaite faire expertiser mon violon.',
        ]);
    }

    public function testAffichageDeLaPageEtDesCoordonnees(): void
    {
        $this->client->request('GET', '/contact');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form.contact-form__form');
        self::assertSelectorTextContains('.contact-aside', 'Bruxelles');
        self::assertSelectorTextContains('.contact-aside', '+32 2 000 00 00');
        self::assertSelectorTextContains('.contact-aside', 'boutique@exemple.test');
        self::assertSelectorTextContains('.contact-aside', 'rendez-vous');
    }

    public function testEnvoiValideTransmetLEmailALaMaisonAvecReplyTo(): void
    {
        $this->soumettre();

        self::assertResponseRedirects('/contact');
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertCount(1, $email->getTo());
        self::assertSame('maison@exemple.test', $email->getTo()[0]->getAddress());
        self::assertSame('camille@client.test', $email->getReplyTo()[0]->getAddress());
        self::assertSame([], $email->getCc());
        self::assertSame([], $email->getBcc());
        self::assertEmailTextBodyContains($email, 'Je souhaite faire expertiser mon violon.');
        self::assertEmailHtmlBodyContains($email, 'Camille Durand');

        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'transmis');
    }

    /** @return list<ContactRequest> */
    private function messagesStockes(): array
    {
        return self::getContainer()->get('doctrine')->getRepository(ContactRequest::class)->findAll();
    }

    public function testEnvoiValideStockeLeMessageMarqueNotifieSansIp(): void
    {
        $this->soumettre();

        $messages = $this->messagesStockes();
        self::assertCount(1, $messages);
        self::assertSame('Camille Durand', $messages[0]->getName());
        self::assertSame('camille@client.test', $messages[0]->getEmail());
        self::assertSame('Expertise', $messages[0]->getSubject());
        self::assertSame(ContactRequestStatus::New, $messages[0]->getStatus());
        self::assertTrue($messages[0]->isNotified());
        self::assertNull($messages[0]->getCustomer());
    }

    public function testUtilisateurConnecteVoitLeFormulairePrerempliEtLeMessageLuiEstLie(): void
    {
        $utilisateur = UserFactory::createOne(['email' => 'lien@client.test', 'firstName' => 'Lise', 'lastName' => 'Martin']);
        $this->client->loginUser($utilisateur);

        $crawler = $this->client->request('GET', '/contact');
        self::assertSame('Lise Martin', $crawler->filter('#contact_form_name')->attr('value'));
        self::assertSame('lien@client.test', $crawler->filter('#contact_form_email')->attr('value'));

        $this->client->submitForm('Envoyer le message', ['contact_form[message]' => 'Un message de client connecté.']);

        $messages = $this->messagesStockes();
        self::assertCount(1, $messages);
        self::assertSame($utilisateur->getId()->toRfc4122(), $messages[0]->getCustomer()?->getId()->toRfc4122());
    }

    public function testLaMentionDInformationEstAffichee(): void
    {
        $this->client->request('GET', '/contact');

        self::assertSelectorTextContains('.contact-form__privacy', '12 mois');
    }

    public function testMessageInvalideRenvoie422SansEmail(): void
    {
        $this->soumettre(['contact_form[email]' => 'pas-un-email', 'contact_form[message]' => 'court']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', "Cette adresse e-mail n'est pas valide.");
        self::assertSelectorTextContains('body', 'au moins 10 caractères');
        self::assertEmailCount(0);
        self::assertSame([], $this->messagesStockes());
    }

    public function testJetonCsrfInvalideRenvoie422SansEmail(): void
    {
        $this->client->request('POST', '/contact', ['contact_form' => [
            'name' => 'Camille',
            'email' => 'camille@client.test',
            'subject' => 'Expertise',
            'message' => 'Un message suffisamment long.',
            '_token' => 'jeton-invalide',
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
    }

    public function testPotDeMielRempliRedirigeSansEnvoi(): void
    {
        $this->soumettre(['contact_form[website]' => 'http://spam.example']);

        self::assertResponseRedirects('/contact');
        self::assertEmailCount(0);
        self::assertSame([], $this->messagesStockes(), 'Le pot de miel rempli ne doit rien stocker.');
    }

    public function testLaQuatriemeSoumissionDeLaMemeIpRenvoie429(): void
    {
        for ($i = 0; $i < 3; ++$i) {
            $this->soumettre();
            self::assertResponseRedirects('/contact');
            self::assertEmailCount(1);
        }

        $this->soumettre();

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('.flash--error', 'trop de messages');
        self::assertEmailCount(0);
    }

    public function testLeLimiteurEstPropreACliqueIp(): void
    {
        for ($i = 0; $i < 3; ++$i) {
            $this->soumettre();
        }

        $this->client->setServerParameter('REMOTE_ADDR', '203.0.113.8');
        self::getContainer()->get('limiter.contact_form')->create('203.0.113.8')->reset();
        $this->soumettre();

        self::assertResponseRedirects('/contact');
    }
}
