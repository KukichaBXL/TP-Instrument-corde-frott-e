<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\AdminTestTrait;
use App\Tests\Support\PaiementTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AdminCommandeTest extends WebTestCase
{
    use AdminTestTrait;
    use Factories;
    use PaiementTestTrait;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function commande(OrderStatus $statut): Order
    {
        $produit = ProductFactory::createOne(['priceInCents' => 29900, 'stock' => 5, 'imageFilename' => 'violon.jpg']);

        return $this->creerCommande(UserFactory::createOne(), [[$produit, 1]], $statut);
    }

    /**
     * @return array{Order, string} commande payée et son identifiant RFC 4122 (administrateur connecté)
     */
    private function commandePayeeEtAdminConnecte(): array
    {
        $commande = $this->commande(OrderStatus::Paid);
        $this->client->loginUser(UserFactory::new()->admin()->create());

        return [$commande, $commande->getId()->toRfc4122()];
    }

    public function testNewEditEtDeleteSontRefuses(): void
    {
        $commande = $this->commande(OrderStatus::PendingPayment);
        $id = $commande->getId()->toRfc4122();
        $this->client->loginUser(UserFactory::new()->admin()->create());

        foreach ([['GET', '/admin/order/new'], ['GET', '/admin/order/'.$id.'/edit'], ['POST', '/admin/order/'.$id.'/delete']] as [$methode, $url]) {
            $this->client->request($methode, $url);
            self::assertResponseStatusCodeSame(403, $methode.' '.$url.' doit être refusé.');
        }
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()));
    }

    /**
     * @return iterable<string, array{OrderStatus, list<string>}>
     */
    public static function boutonsParStatut(): iterable
    {
        yield 'en attente de paiement' => [OrderStatus::PendingPayment, ['cancel']];
        yield 'payée' => [OrderStatus::Paid, ['refund', 'ship']];
        yield 'expédiée' => [OrderStatus::Shipped, ['refund']];
        yield 'annulée' => [OrderStatus::Cancelled, []];
        yield 'remboursée' => [OrderStatus::Refunded, []];
    }

    /**
     * @param list<string> $attendus transitions dont un bouton doit être affiché (ordre alphabétique)
     */
    #[DataProvider('boutonsParStatut')]
    public function testLesBoutonsAffichesDependentDuStatutEtNeProposentJamaisPayer(OrderStatus $statut, array $attendus): void
    {
        $commande = $this->commande($statut);
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $crawler = $this->client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $vus = [];
        foreach ($crawler->filter('form[action*="/admin/transitions-commande/"]') as $formulaire) {
            self::assertSame(1, preg_match('#/transitions-commande/[0-9a-f-]{36}/(ship|cancel|refund)\?#', $formulaire instanceof \DOMElement ? $formulaire->getAttribute('action') : '', $m), 'Seules ship, cancel et refund sont exposées.');
            $vus[] = $m[1];
        }
        sort($vus);
        self::assertSame($attendus, $vus, 'Boutons de transition affichés pour le statut '.$statut->value);
        self::assertStringNotContainsString('Payer', $crawler->filter('form[action*="/admin/transitions-commande/"]')->count() > 0 ? $crawler->filter('form[action*="/admin/transitions-commande/"]')->text() : '', 'Aucun bouton « Payer ».');
        self::assertStringNotContainsString('/pay?', (string) $this->client->getResponse()->getContent(), 'Aucune URL de transition « pay ».');
    }

    public function testLaRouteDeTransitionRefuseLeGet(): void
    {
        [, $id] = $this->commandePayeeEtAdminConnecte();

        $this->client->request('GET', '/admin/transitions-commande/'.$id.'/ship');

        self::assertResponseStatusCodeSame(405);
    }

    public function testUnJetonInvalideNAppliqueAucuneTransition(): void
    {
        [$commande, $id] = $this->commandePayeeEtAdminConnecte();
        $this->injecterJeton($this->client, 'admin_order_ship_'.$id, 'bon-jeton');

        $this->client->request('POST', '/admin/transitions-commande/'.$id.'/ship?_token=mauvais-jeton');

        self::assertResponseRedirects();
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande->getId()), 'Aucune transition sans jeton valide.');
    }

    public function testUnJetonAbsentNAppliqueAucuneTransition(): void
    {
        [$commande, $id] = $this->commandePayeeEtAdminConnecte();

        $this->client->request('POST', '/admin/transitions-commande/'.$id.'/ship');

        self::assertResponseRedirects();
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande->getId()));
    }

    public function testPayDansLUrlRenvoieUn404(): void
    {
        $commande = $this->commande(OrderStatus::PendingPayment);
        $id = $commande->getId()->toRfc4122();
        $this->client->loginUser(UserFactory::new()->admin()->create());
        $this->injecterJeton($this->client, 'admin_order_pay_'.$id, 'bon-jeton');

        $this->client->request('POST', '/admin/transitions-commande/'.$id.'/pay?_token=bon-jeton');

        self::assertResponseStatusCodeSame(404);
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()));
    }

    public function testTransitionValideAfficheUnFlashEtRedirigeVersLeDetail(): void
    {
        [$commande, $id] = $this->commandePayeeEtAdminConnecte();
        $this->injecterJeton($this->client, 'admin_order_ship_'.$id, 'bon-jeton');

        $this->client->request('POST', '/admin/transitions-commande/'.$id.'/ship?_token=bon-jeton');

        self::assertResponseRedirects();
        self::assertStringContainsString('/admin/order/'.$id, (string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame(OrderStatus::Shipped, $this->statutEnBase($commande->getId()));
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'La transition a été appliquée');
    }

    public function testTransitionImpossibleAfficheUnFlashDErreurSansChangerLeStatut(): void
    {
        $commande = $this->commande(OrderStatus::Cancelled);
        $id = $commande->getId()->toRfc4122();
        $this->client->loginUser(UserFactory::new()->admin()->create());
        $this->injecterJeton($this->client, 'admin_order_ship_'.$id, 'bon-jeton');

        $this->client->request('POST', '/admin/transitions-commande/'.$id.'/ship?_token=bon-jeton');

        self::assertResponseRedirects();
        self::assertSame(OrderStatus::Cancelled, $this->statutEnBase($commande->getId()));
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'impossible dans l\'état actuel');
    }
}
