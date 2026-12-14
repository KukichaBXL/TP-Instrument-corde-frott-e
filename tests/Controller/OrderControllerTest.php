<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testListeDesCommandesRedirigeUnAnonymeVersLaConnexion(): void
    {
        $this->client->request('GET', '/mes-commandes');

        self::assertResponseRedirects('/connexion');
    }

    public function testLaListeNAffichePasLesCommandesDesAutresClients(): void
    {
        $moi = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $produitA = ProductFactory::createOne(['name' => 'Produit de moi', 'priceInCents' => 11100, 'stock' => 5, 'imageFilename' => 'violon.jpg']);
        $produitB = ProductFactory::createOne(['name' => 'Produit autre', 'priceInCents' => 22200, 'stock' => 5, 'imageFilename' => 'violon.jpg']);
        OrderFactory::new(['customer' => $moi])->withLignes([[$produitA, 1]])->withStatut(OrderStatus::PendingPayment)->create();
        OrderFactory::new(['customer' => $autre])->withLignes([[$produitB, 1]])->withStatut(OrderStatus::PendingPayment)->create();

        $this->client->loginUser($moi);
        $this->client->request('GET', '/mes-commandes');

        self::assertResponseIsSuccessful();
        $contenu = (string) $this->client->getResponse()->getContent();
        self::assertMatchesRegularExpression('/111[,.]00/', $contenu, 'Le total de ma commande doit apparaître.');
        self::assertDoesNotMatchRegularExpression('/222[,.]00/', $contenu, "La commande d'un autre client ne doit pas apparaître.");
    }

    public function testLeDetailAffichePourLeProprietaire(): void
    {
        $moi = UserFactory::createOne();
        $produit = ProductFactory::createOne(['name' => 'Violon A', 'priceInCents' => 29900, 'stock' => 5, 'imageFilename' => 'violon.jpg']);
        $commande = OrderFactory::new(['customer' => $moi])->withLignes([[$produit, 1]])->withStatut(OrderStatus::PendingPayment)->create();

        $this->client->loginUser($moi);
        $this->client->request('GET', '/mes-commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Violon A');
    }

    public function testLaCommandeDUnAutreClientEstInterdite(): void
    {
        $produit = ProductFactory::createOne(['priceInCents' => 29900, 'stock' => 5, 'imageFilename' => 'violon.jpg']);
        $commande = OrderFactory::new(['customer' => UserFactory::createOne()])->withLignes([[$produit, 1]])->withStatut(OrderStatus::PendingPayment)->create();

        $this->client->loginUser(UserFactory::createOne());
        $this->client->request('GET', '/mes-commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(403);
    }

    public function testUnUuidInconnuDonneUne404(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/mes-commandes/'.Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    private function commandeAvecNoteInterne(User $client, OrderStatus $statut, ?string $note = 'NOTE-INTERNE-CONFIDENTIELLE'): Order
    {
        $produit = ProductFactory::createOne(['name' => 'Violon A', 'priceInCents' => 29900, 'stock' => 5, 'imageFilename' => 'violon.jpg']);
        $commande = OrderFactory::new(['customer' => $client])->withLignes([[$produit, 1]])->withStatut($statut)->create();
        $commande->setInternalNote($note);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        return $commande;
    }

    public function testLeDetailAfficheTransporteurSuiviEtDatesMaisJamaisLaNoteInterne(): void
    {
        $moi = UserFactory::createOne();
        $commande = $this->commandeAvecNoteInterne($moi, OrderStatus::Shipped);

        $this->client->loginUser($moi);
        $this->client->request('GET', '/mes-commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Colissimo', $html, 'Le transporteur doit apparaître.');
        self::assertStringContainsString((string) $commande->getTrackingNumber(), $html, 'Le numéro de suivi doit apparaître.');
        self::assertStringContainsString('Payée le', $html);
        self::assertStringContainsString('Expédiée le', $html);
        self::assertStringContainsString($commande->getShippedAt()->format('d/m/Y'), $html);
        self::assertStringNotContainsString('NOTE-INTERNE-CONFIDENTIELLE', $html, 'La note interne ne doit jamais être visible du client.');
    }

    public function testLeDetailNAffichePasLeMotifDeRemboursementNiLaNoteMaisLaDate(): void
    {
        $moi = UserFactory::createOne();
        $commande = $this->commandeAvecNoteInterne($moi, OrderStatus::Refunded);
        self::assertSame('Remboursement de démonstration', $commande->getRefundReason(), 'Pré-condition : un motif existe.');

        $this->client->loginUser($moi);
        $this->client->request('GET', '/mes-commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Remboursée le', $html);
        self::assertStringNotContainsString('Remboursement de démonstration', $html, 'Le motif est interne.');
        self::assertStringNotContainsString('NOTE-INTERNE-CONFIDENTIELLE', $html);
    }
}
