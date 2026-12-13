<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Order;
use App\Exception\CheckoutException;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\CartService;
use App\Service\CheckoutService;
use App\Tests\Support\AdresseTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Refus de la commande pour un compte dont l'adresse e-mail n'est pas confirmée (ADR 0007 §6).
 */
final class CheckoutServiceVerificationTest extends KernelTestCase
{
    use AdresseTestTrait;
    use Factories;
    use ResetDatabase;

    private CheckoutService $checkout;
    private CartService $cart;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $conteneur = self::getContainer();

        $requete = new Request();
        $requete->setSession(new Session(new MockArraySessionStorage()));
        $conteneur->get(RequestStack::class)->push($requete);

        $this->checkout = $conteneur->get(CheckoutService::class);
        $this->cart = $conteneur->get(CartService::class);
        $this->em = $conteneur->get(EntityManagerInterface::class);
    }

    public function testUnCompteNonVerifieLeveCheckoutExceptionSansRienEcrireNiViderLePanier(): void
    {
        $client = UserFactory::new()->nonVerifie()->create();
        $this->cart->add(ProductFactory::createOne(['priceInCents' => 29900, 'stock' => 5, 'imageFilename' => 'violon.jpg']), 2);
        $adresse = self::carnet($client);

        try {
            $this->checkout->placeOrder($client, $adresse);
            self::fail('Un compte non vérifié ne doit pas pouvoir commander.');
        } catch (CheckoutException $exception) {
            self::assertSame(CheckoutException::emailNotVerified()->getMessage(), $exception->getMessage());
        }

        self::assertSame(0, $this->em->getRepository(Order::class)->count([]), 'Aucune commande ne doit être créée.');
        self::assertFalse($this->cart->getCart()->isEmpty(), 'Le panier doit rester intact.');
    }

    public function testUnCompteVerifieCommandeNormalement(): void
    {
        $client = UserFactory::createOne();
        $this->cart->add(ProductFactory::createOne(['priceInCents' => 29900, 'stock' => 5, 'imageFilename' => 'violon.jpg']), 2);

        $commande = $this->checkout->placeOrder($client, self::carnet($client));

        self::assertSame(59800, $commande->getTotalInCents());
        self::assertTrue($this->cart->getCart()->isEmpty());
    }
}
