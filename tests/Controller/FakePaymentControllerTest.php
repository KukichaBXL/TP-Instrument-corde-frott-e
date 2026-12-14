<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\AddressFactory;
use App\Factory\UserFactory;
use App\Service\CartService;
use App\Tests\Support\PaiementTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class FakePaymentControllerTest extends WebTestCase
{
    use Factories;
    use PaiementTestTrait;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /**
     * Commande en attente de 2 violons (stock 5) pour un client connecté.
     *
     * @return array{User, Order, Product}
     */
    private function commandeDuClientConnecte(int $quantite = 2): array
    {
        $client = UserFactory::createOne();
        $violon = $this->creerProduit();
        $commande = $this->creerCommande($client, [[$violon, $quantite]]);
        $this->client->loginUser($client);

        return [$client, $commande, $violon];
    }

    /** Jeton CSRF lu sur l'écran de paiement, comme le ferait un navigateur. */
    private function jetonDepuisLEcran(Order $commande): string
    {
        $crawler = $this->client->request('GET', '/paiement-factice/'.$commande->getId()->toRfc4122());
        self::assertResponseIsSuccessful('L\'écran de paiement doit s\'afficher.');

        return $crawler->filter('input[name="_token"]')->attr('value');
    }

    private function poster(Order $commande, string $resultat, ?string $jeton): void
    {
        $this->client->request(
            'POST',
            '/paiement-factice/'.$commande->getId()->toRfc4122().'/'.$resultat,
            null === $jeton ? [] : ['_token' => $jeton],
        );
    }

    /** Dépose un jeton CSRF connu dans la session courante (celle du client connecté). */
    private function injecterJeton(Order $commande, string $jeton): void
    {
        $cookie = $this->client->getCookieJar()->get('MOCKSESSID');
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->setId($cookie->getValue());
        $session->start();
        $session->set('_csrf/fake_payment_'.$commande->getId()->toRfc4122(), $jeton);
        $session->save();
    }

    public function testUnAnonymeEstRedirigeVersLaConnexion(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]]);
        $id = $commande->getId()->toRfc4122();

        foreach (['/paiement/'.$id, '/paiement-factice/'.$id] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/connexion', null, 'Un anonyme doit être renvoyé vers la connexion : '.$url);
        }
    }

    public function testLeParcoursAfficheLEcranAvecTroisBoutons(): void
    {
        [, $commande] = $this->commandeDuClientConnecte();
        $id = $commande->getId()->toRfc4122();

        $this->client->request('GET', '/paiement/'.$id);
        self::assertResponseRedirects('/paiement-factice/'.$id);

        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertCount(3, $crawler->filter('form[action^="/paiement-factice/'.$id.'/"] button'), 'Trois boutons de simulation attendus.');
        self::assertSelectorTextContains('body', 'Paiement simulé');
        self::assertSelectorTextContains('body', '598,00');
    }

    public function testSuccesPayeLaCommandeEtEnvoieLEmail(): void
    {
        [$client, $commande, $violon] = $this->commandeDuClientConnecte();
        $id = $commande->getId()->toRfc4122();
        $jeton = $this->jetonDepuisLEcran($commande);

        $this->poster($commande, 'succes', $jeton);

        self::assertResponseRedirects('/mes-commandes/'.$id);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailHeaderSame($email, 'to', $client->getEmail());
        self::assertEmailAddressContains($email, 'from', 'boutique@exemple.test');
        self::assertSame(self::getContainer()->getParameter('app.brand_name'), $email->getFrom()[0]->getName(), "Nom d'expéditeur issu de app.mailer_from.");
        self::assertSame("L'Âme & l'Archet", $email->getFrom()[0]->getName(), 'Le nom de la maison doit être celui de la marque.');
        self::assertEmailTextBodyContains($email, 'Violon A');
        self::assertEmailTextBodyContains($email, '598,00');
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande->getId()));
        self::assertSame(3, $this->stockEnBase($violon->getId()), 'Le stock doit baisser de la quantité commandée.');

        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Paiement accepté');
        self::assertSelectorNotExists('a.button', 'Le bouton Payer doit disparaître.');
    }

    public function testEchecGardeLaCommandeEnAttenteEtAfficheLeBoutonPayer(): void
    {
        [, $commande, $violon] = $this->commandeDuClientConnecte();
        $id = $commande->getId()->toRfc4122();
        $jeton = $this->jetonDepuisLEcran($commande);

        $this->poster($commande, 'echec', $jeton);

        self::assertResponseRedirects('/mes-commandes/'.$id);
        self::assertEmailCount(0);
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()));
        self::assertSame(5, $this->stockEnBase($violon->getId()));

        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--danger', 'fonds insuffisants');
        self::assertSelectorTextContains('a.button', 'Payer');
    }

    public function testAbandonAnnuleLaCommande(): void
    {
        [, $commande, $violon] = $this->commandeDuClientConnecte();
        $id = $commande->getId()->toRfc4122();
        $jeton = $this->jetonDepuisLEcran($commande);

        $this->poster($commande, 'abandon', $jeton);

        self::assertResponseRedirects('/mes-commandes/'.$id);
        // ADR 0008 : l'abandon envoie un email d'annulation au client.
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailHeaderSame($email, 'to', $commande->getCustomer()->getEmail());
        self::assertEmailHeaderSame($email, 'subject', 'Votre commande du '.$commande->getCreatedAt()->format('d/m/Y').' a été annulée');
        self::assertSame(OrderStatus::Cancelled, $this->statutEnBase($commande->getId()));
        self::assertSame(5, $this->stockEnBase($violon->getId()));

        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--info', 'abandonné');
        self::assertSelectorNotExists('a.button', 'Une commande annulée ne se paie plus.');
    }

    public function testLaCommandeDUnAutreClientEstInterditeSurLesTroisRoutes(): void
    {
        $proprietaire = UserFactory::createOne();
        $violon = $this->creerProduit();
        $commande = $this->creerCommande($proprietaire, [[$violon, 2]]);
        $id = $commande->getId()->toRfc4122();
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/paiement/'.$id);
        self::assertResponseStatusCodeSame(403, 'GET /paiement/{id} doit être refusé.');

        $this->client->request('GET', '/paiement-factice/'.$id);
        self::assertResponseStatusCodeSame(403, 'GET /paiement-factice/{id} doit être refusé.');

        // Jeton valide dans la session de l'attaquant : seul le voter doit refuser.
        $this->injecterJeton($commande, 'jeton-attaquant');
        $this->poster($commande, 'succes', 'jeton-attaquant');
        self::assertResponseStatusCodeSame(403, 'Le POST doit être refusé par le voter.');

        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()));
        self::assertSame(5, $this->stockEnBase($violon->getId()));
        self::assertEmailCount(0);
    }

    public function testJetonInvalideOuAbsentNeChangeRien(): void
    {
        [, $commande, $violon] = $this->commandeDuClientConnecte();

        foreach (['jeton-invalide', null] as $jeton) {
            $this->poster($commande, 'succes', $jeton);

            self::assertResponseStatusCodeSame(302);
            self::assertEmailCount(0);
            self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()), 'Aucun changement de statut sans jeton valide.');
            self::assertSame(5, $this->stockEnBase($violon->getId()));
        }
    }

    public function testUnJetonDUneAutreCommandeEstRefuse(): void
    {
        [$client, $commande, $violon] = $this->commandeDuClientConnecte();
        $autre = $this->creerCommande($client, [[$this->creerProduit('Autre', 1000, 5), 1]]);
        $jetonAutre = $this->jetonDepuisLEcran($autre);

        $this->poster($commande, 'succes', $jetonAutre);

        self::assertEmailCount(0);
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()), 'Le jeton est lié à la commande.');
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($autre->getId()));
        self::assertSame(5, $this->stockEnBase($violon->getId()));
    }

    public function testUnResultatInconnuDonne404(): void
    {
        [, $commande] = $this->commandeDuClientConnecte();
        $jeton = $this->jetonDepuisLEcran($commande);

        $this->poster($commande, 'gratuit', $jeton);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()));
    }

    public function testUneCommandeDejaPayeeOuAnnuleeEstRefusee(): void
    {
        foreach ([OrderStatus::Paid, OrderStatus::Cancelled] as $statut) {
            $client = UserFactory::createOne();
            $violon = $this->creerProduit('Violon '.$statut->value, 29900, 5);
            $commande = $this->creerCommande($client, [[$violon, 1]], $statut);
            $stockInitial = $this->stockEnBase($violon->getId());
            $id = $commande->getId()->toRfc4122();
            $this->client->loginUser($client);

            // GET : redirection avec avertissement, y compris depuis /paiement/{id}.
            foreach (['/paiement/'.$id, '/paiement-factice/'.$id] as $url) {
                $this->client->request('GET', $url);
                self::assertResponseRedirects('/mes-commandes/'.$id, null, $statut->value.' : '.$url);
                $this->client->followRedirect();
                self::assertSelectorTextContains('.flash--warning', 'pas en attente de paiement');
            }

            // POST Succès avec un jeton valide (injecté) : NotPayable.
            $this->injecterJeton($commande, 'jeton-test');
            $this->poster($commande, 'succes', 'jeton-test');
            self::assertResponseRedirects('/mes-commandes/'.$id);
            $this->client->followRedirect();
            self::assertSelectorTextContains('.flash--warning', 'pas en attente de paiement');

            self::assertSame($statut, $this->statutEnBase($commande->getId()));
            self::assertSame($stockInitial, $this->stockEnBase($violon->getId()), 'Aucun décrément pour '.$statut->value);
            self::assertEmailCount(0);
        }
    }

    public function testLeDoubleSuccesNeDecrementeEtNEnvoieQuUneFois(): void
    {
        [, $commande, $violon] = $this->commandeDuClientConnecte();
        $jeton = $this->jetonDepuisLEcran($commande);

        $this->poster($commande, 'succes', $jeton);
        self::assertEmailCount(1);

        $this->poster($commande, 'succes', $jeton);
        self::assertEmailCount(0, null, 'Le rejeu ne doit envoyer aucun second email.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--warning', 'pas en attente de paiement');

        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande->getId()));
        self::assertSame(3, $this->stockEnBase($violon->getId()), 'Un seul décrément au total.');
    }

    public function testUnStockDevenuInsuffisantRefuseLePaiement(): void
    {
        [, $commande, $violon] = $this->commandeDuClientConnecte(3);
        $jeton = $this->jetonDepuisLEcran($commande);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->find(Product::class, $violon->getId())->setStock(2);
        $em->flush();

        $this->poster($commande, 'succes', $jeton);

        self::assertResponseRedirects('/mes-commandes/'.$commande->getId()->toRfc4122());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--warning', 'Stock insuffisant');
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()));
        self::assertSame(2, $this->stockEnBase($violon->getId()), 'Aucun décrément.');
        self::assertEmailCount(0);
    }

    public function testParcoursCompletPanierCommandePaiement(): void
    {
        $client = UserFactory::createOne();
        AddressFactory::new(['owner' => $client])->parDefaut()->create();
        $violon = $this->creerProduit();
        $this->client->loginUser($client);
        $cookie = $this->client->getCookieJar()->get('MOCKSESSID');
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->setId($cookie->getValue());
        $session->start();
        $session->set(CartService::SESSION_KEY, [$violon->getId()->toRfc4122() => 2]);
        $session->save();

        $crawler = $this->client->request('GET', '/commande');
        $this->client->submit($crawler->selectButton('Confirmer la commande')->form());
        self::assertResponseStatusCodeSame(302);
        $this->client->followRedirect(); // /paiement/{id}
        $crawler = $this->client->followRedirect(); // /paiement-factice/{id}
        self::assertResponseIsSuccessful();

        $formulaire = $crawler->filter('form[action$="/succes"]')->form();
        $this->client->submit($formulaire);

        self::assertResponseRedirects();
        $commande = $this->em()->getRepository(Order::class)->findOneBy([]);
        self::assertSame(OrderStatus::Paid, $commande->getStatus());
        self::assertSame(3, $this->stockEnBase($violon->getId()));
        self::assertEmailCount(1);
    }
}
