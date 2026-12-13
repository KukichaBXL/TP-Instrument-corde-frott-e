<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Tests\Support\AdresseTestTrait;
use App\Tests\Support\PaiementTestTrait;
use App\Tests\Support\PanierTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Un compte dont l'adresse e-mail n'est pas confirmée ne peut ni commander ni payer (ADR 0007 §6) ;
 * un compte vérifié n'est pas affecté.
 */
final class CompteNonVerifieTest extends WebTestCase
{
    use AdresseTestTrait;
    use Factories;
    use PaiementTestTrait;
    use PanierTestTrait;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function nombreDeCommandes(): int
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->count([]);
    }

    /** Client connecté (vérifié ou non) avec une adresse et un violon dans le panier. */
    private function clientAvecPanier(bool $verifie): User
    {
        $client = $verifie ? UserFactory::createOne() : UserFactory::new()->nonVerifie()->create();
        self::carnet($client);
        $this->client->loginUser($client);
        $this->remplirPanier($this->client, [[$this->creerProduit(), 1]]);

        return $client;
    }

    /** @return array{Order, Product} */
    private function commandeEnAttente(User $client): array
    {
        $produit = $this->creerProduit('Violon V', 29900, 5);

        return [$this->creerCommande($client, [[$produit, 2]]), $produit];
    }

    /** Dépose un jeton CSRF connu dans la session courante (celle du client connecté). */
    private function injecterJeton(Order $commande, string $jeton): void
    {
        $cookie = $this->client->getCookieJar()->get('MOCKSESSID');
        self::assertNotNull($cookie);
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->setId($cookie->getValue());
        $session->start();
        $session->set('_csrf/fake_payment_'.$commande->getId()->toRfc4122(), $jeton);
        $session->save();
    }

    public function testLaPageDeCommandeAfficheLeBandeauSansFormulaireDeCommande(): void
    {
        $this->clientAvecPanier(false);

        $crawler = $this->client->request('GET', '/commande');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.verify-notice', 'Le bandeau « adresse non confirmée » est attendu.');
        self::assertCount(1, $crawler->filter('form[action="/verification-email/renvoyer"] input[name="retour"][value="commande"]'), 'Le renvoi doit revenir à la commande.');
        self::assertCount(0, $crawler->filter('form[action="/commande"]'), 'Aucun formulaire de commande.');
        self::assertSelectorNotExists('button:contains("Confirmer la commande")');
    }

    public function testUnPostSurLaCommandeNeCreeAucuneCommandeEtRedirigeVersLaPage(): void
    {
        $this->clientAvecPanier(false);

        $this->client->request('POST', '/commande', ['checkout_form' => ['address' => 'x']]);

        self::assertResponseRedirects('/commande');
        self::assertSame(0, $this->nombreDeCommandes(), 'Un compte non vérifié ne doit jamais produire de commande.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Confirmez votre adresse e-mail avant de passer commande');
    }

    public function testLaPageDeCommandeDUnCompteVerifieAffichePasLeBandeauEtLeFormulaire(): void
    {
        $this->clientAvecPanier(true);

        $crawler = $this->client->request('GET', '/commande');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.verify-notice');
        self::assertCount(1, $crawler->filter('button:contains("Confirmer la commande")'));
    }

    public function testLeDemarragePaiementRedirigeVersLaCommandeSansTransition(): void
    {
        $client = UserFactory::new()->nonVerifie()->create();
        [$commande] = $this->commandeEnAttente($client);
        $this->client->loginUser($client);
        $id = $commande->getId()->toRfc4122();

        $this->client->request('GET', '/paiement/'.$id);

        self::assertResponseRedirects('/mes-commandes/'.$id, null, 'Aucune redirection vers la passerelle pour un compte non vérifié.');
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()));
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Confirmez votre adresse e-mail avant de payer');
    }

    public function testLEcranDePaiementFactifRedirigeVersLaCommande(): void
    {
        $client = UserFactory::new()->nonVerifie()->create();
        [$commande] = $this->commandeEnAttente($client);
        $this->client->loginUser($client);
        $id = $commande->getId()->toRfc4122();

        $this->client->request('GET', '/paiement-factice/'.$id);

        self::assertResponseRedirects('/mes-commandes/'.$id);
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function resultatsDePaiement(): iterable
    {
        yield 'succès' => ['succes'];
        yield 'échec' => ['echec'];
        yield 'abandon' => ['abandon'];
    }

    #[DataProvider('resultatsDePaiement')]
    public function testUnResultatDePaiementFactifEstIgnorePourUnCompteNonVerifie(string $resultat): void
    {
        $client = UserFactory::new()->nonVerifie()->create();
        [$commande, $violon] = $this->commandeEnAttente($client);
        $this->client->loginUser($client);
        $this->client->request('GET', '/mes-commandes');
        $this->injecterJeton($commande, 'jeton-de-test');
        $id = $commande->getId()->toRfc4122();

        $this->client->request('POST', '/paiement-factice/'.$id.'/'.$resultat, ['_token' => 'jeton-de-test']);

        self::assertResponseRedirects('/mes-commandes/'.$id);
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()), 'Aucune transition ne doit avoir lieu.');
        self::assertSame(5, $this->stockEnBase($violon->getId()), 'Le stock ne doit pas bouger.');
        self::assertEmailCount(0);
    }

    public function testLaFicheCommandeRemplaceLeBoutonPayerParLeBandeau(): void
    {
        $client = UserFactory::new()->nonVerifie()->create();
        [$commande] = $this->commandeEnAttente($client);
        $this->client->loginUser($client);

        $crawler = $this->client->request('GET', '/mes-commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.verify-notice');
        self::assertCount(0, $crawler->filter('a[href^="/paiement/"]'), 'Pas de bouton « Payer » pour un compte non vérifié.');
    }

    public function testLaFicheCommandeDUnCompteVerifieGardeLeBoutonPayerEtLePaiementFonctionne(): void
    {
        $client = UserFactory::createOne();
        [$commande] = $this->commandeEnAttente($client);
        $this->client->loginUser($client);
        $id = $commande->getId()->toRfc4122();

        $crawler = $this->client->request('GET', '/mes-commandes/'.$id);

        self::assertSelectorNotExists('.verify-notice');
        self::assertCount(1, $crawler->filter('a[href="/paiement/'.$id.'"]'), 'Le bouton « Payer » est attendu.');
        $this->client->request('GET', '/paiement/'.$id);
        self::assertResponseRedirects('/paiement-factice/'.$id);
    }

    public function testUnCompteVerifieMenantAuPaiementReussitToujours(): void
    {
        $client = UserFactory::createOne();
        [$commande, $violon] = $this->commandeEnAttente($client);
        $this->client->loginUser($client);
        $id = $commande->getId()->toRfc4122();
        $crawler = $this->client->request('GET', '/paiement-factice/'.$id);
        $jeton = $crawler->filter('input[name="_token"]')->attr('value');

        $this->client->request('POST', '/paiement-factice/'.$id.'/succes', ['_token' => $jeton]);

        self::assertResponseRedirects('/mes-commandes/'.$id);
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande->getId()));
        self::assertSame(3, $this->stockEnBase($violon->getId()));
    }
}
