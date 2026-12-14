<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Langue de la vitrine : cookie `locale`, sélecteur FR / EN, back-office toujours en français.
 */
final class LocaleTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testLaVitrineEstEnFrancaisParDefaut(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="fr"]');
        self::assertSelectorTextContains('.hero__actions', 'Découvrir la collection');
    }

    public function testLAccueilEstEnAnglaisAvecLeCookie(): void
    {
        $this->client->getCookieJar()->set(new Cookie('locale', 'en'));
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="en"]');
        self::assertSelectorTextContains('.hero__actions', 'Discover the collection');
        self::assertStringNotContainsString('Découvrir la collection', (string) $this->client->getResponse()->getContent());
        self::assertSelectorTextContains('.main-nav', 'The House');
    }

    public function testUnCookieInconnuRetombeSurLeFrancais(): void
    {
        $this->client->getCookieJar()->set(new Cookie('locale', 'de'));
        $this->client->request('GET', '/');

        self::assertSelectorExists('html[lang="fr"]');
    }

    public function testLesMontantsSuiventLaLangue(): void
    {
        $this->client->getCookieJar()->set(new Cookie('locale', 'en'));
        $this->client->request('GET', '/panier');

        self::assertSelectorTextContains('h1', 'Your basket');
    }

    public function testLeBackOfficeResteEnFrancaisMemeAvecLeCookieAnglais(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());
        $this->client->getCookieJar()->set(new Cookie('locale', 'en'));
        $this->client->request('GET', '/admin');
        $this->client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSame('fr', $this->client->getRequest()->getLocale());
        self::assertSelectorExists('html[lang="fr"]');
    }

    public function testLeSelecteurPoseLeCookieEtRevientALaPage(): void
    {
        $jeton = $this->jetonDuSelecteur();

        $this->client->request('POST', '/langue/en', ['_token' => $jeton, 'redirect' => '/catalogue?page=2']);

        self::assertResponseRedirects('/catalogue?page=2');
        $cookie = $this->client->getResponse()->headers->getCookies()[0];
        self::assertSame('locale', $cookie->getName());
        self::assertSame('en', $cookie->getValue());
        self::assertSame('lax', $cookie->getSameSite());
        self::assertTrue($cookie->isHttpOnly());
        self::assertGreaterThan(time() + 300 * 86400, $cookie->getExpiresTime());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function redirectionsRefusees(): iterable
    {
        yield 'protocole relatif' => ['//evil.test'];
        yield 'url absolue' => ['https://evil.test/x'];
        yield 'antislash' => ['/\\evil.test'];
        yield 'tabulation' => ["/\t/evil.test"];
        yield 'vide' => [''];
        yield 'sans barre' => ['evil.test'];
    }

    /**
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('redirectionsRefusees')]
    public function testUneRedirectionExterneEstRefusee(string $cible): void
    {
        $jeton = $this->jetonDuSelecteur();

        $this->client->request('POST', '/langue/en', ['_token' => $jeton, 'redirect' => $cible]);

        self::assertResponseRedirects('/');
    }

    public function testUnJetonCsrfInvalideEstRefuse(): void
    {
        $this->jetonDuSelecteur();

        $this->client->request('POST', '/langue/en', ['_token' => 'faux', 'redirect' => '/']);

        self::assertResponseStatusCodeSame(403);
        self::assertCount(0, $this->client->getResponse()->headers->getCookies());
    }

    public function testUneLangueInconnueNEstPasUneRoute(): void
    {
        $jeton = $this->jetonDuSelecteur();

        $this->client->request('POST', '/langue/de', ['_token' => $jeton]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testLeSelecteurNEstPasAccessibleEnGet(): void
    {
        $this->client->request('GET', '/langue/en');

        self::assertResponseStatusCodeSame(405);
    }

    public function testLaLangueDuClientConnecteEstEnregistree(): void
    {
        $client = UserFactory::createOne();
        $this->client->loginUser($client);
        $jeton = $this->jetonDuSelecteur();

        $this->client->request('POST', '/langue/en', ['_token' => $jeton, 'redirect' => '/mon-compte']);

        self::assertResponseRedirects('/mon-compte');
        $utilisateur = self::getContainer()->get('doctrine')->getRepository(User::class)->find($client->getId());
        self::assertSame('en', $utilisateur->getLocale());
    }

    public function testLInscriptionMemoriseLaLangueDuVisiteur(): void
    {
        $this->client->getCookieJar()->set(new Cookie('locale', 'en'));
        $crawler = $this->client->request('GET', '/inscription');
        $formulaire = $crawler->selectButton('Sign up')->form([
            'registration_form[email]' => 'visiteur@exemple.test',
            'registration_form[plainPassword][first]' => 'Violon!2026x',
            'registration_form[plainPassword][second]' => 'Violon!2026x',
        ]);
        $this->client->submit($formulaire);

        $utilisateur = self::getContainer()->get('doctrine')->getRepository(User::class)->findOneBy(['email' => 'visiteur@exemple.test']);
        self::assertNotNull($utilisateur);
        self::assertSame('en', $utilisateur->getLocale());
    }

    public function testLesMessagesDeValidationSontTraduits(): void
    {
        $this->client->getCookieJar()->set(new Cookie('locale', 'en'));
        $this->client->request('POST', '/contact', ['contact_form' => ['name' => '', 'email' => 'x', 'subject' => 'Autre', 'message' => 'court']]);

        self::assertSelectorTextContains('.contact-form', 'Please enter your name.');
    }

    private function jetonDuSelecteur(): string
    {
        $crawler = $this->client->request('GET', '/');

        return (string) $crawler->filter('.locale-switch input[name="_token"]')->attr('value');
    }
}
