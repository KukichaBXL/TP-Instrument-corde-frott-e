<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Payment\PaymentGatewayInterface;
use App\Tests\Support\AdminTestTrait;
use App\Tests\Support\PaiementTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Les routes du paiement factice doivent disparaître (404) si la passerelle active n'est plus la passerelle factice.
 */
final class FakePaymentGardeTest extends WebTestCase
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

    /** Remplace la passerelle du conteneur par une passerelle « Stripe » simulée. */
    private function basculerSurUneAutrePasserelle(): void
    {
        $autre = new class implements PaymentGatewayInterface {
            public function createPaymentUrl(Order $order): string
            {
                return 'https://passerelle.exemple.test/pay/'.$order->getId()->toRfc4122();
            }
        };
        self::getContainer()->set(PaymentGatewayInterface::class, $autre);
    }

    public function testLEcranFactifEstEnTouteLogique404SiLaPasserelleChange(): void
    {
        $client = UserFactory::createOne();
        $commande = $this->creerCommande($client, [[$this->creerProduit(), 1]]);
        $this->client->loginUser($client);
        $this->basculerSurUneAutrePasserelle();

        $this->client->request('GET', '/paiement-factice/'.$commande->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404, 'L\'écran factice doit être masqué quand une autre passerelle est active.');
    }

    public function testLeResultatFactifNEstPasPrisEnCompteSiLaPasserelleChange(): void
    {
        $client = UserFactory::createOne();
        $produit = $this->creerProduit('Violon A', 29900, 5);
        $commande = $this->creerCommande($client, [[$produit, 2]]);
        $this->client->loginUser($client);
        // Le conteneur (et donc la passerelle de remplacement) doit survivre aux 3 requêtes.
        $this->client->disableReboot();
        $this->basculerSurUneAutrePasserelle();

        $id = $commande->getId();
        $produitId = $produit->getId();
        // Jeton CSRF valide : sans lui, le refus viendrait de la protection CSRF et non de la garde testée.
        $this->injecterJeton($this->client, 'fake_payment_'.$id->toRfc4122(), 'jeton-valide');
        foreach (['succes', 'echec', 'abandon'] as $resultat) {
            $this->client->request('POST', '/paiement-factice/'.$id->toRfc4122().'/'.$resultat, ['_token' => 'jeton-valide']);
            self::assertResponseStatusCodeSame(404, \sprintf('Le résultat « %s » doit être refusé en 404.', $resultat));
        }

        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($id), 'La commande ne doit pas avoir changé de statut.');
        self::assertSame(5, $this->stockEnBase($produitId), 'Le stock ne doit pas avoir bougé.');
    }
}
