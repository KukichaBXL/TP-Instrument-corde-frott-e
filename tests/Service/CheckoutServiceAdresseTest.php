<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Order;
use App\Entity\Product;
use App\Exception\CheckoutException;
use App\Factory\AddressFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\CartService;
use App\Service\CheckoutService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Adresse de livraison au checkout : snapshot dans la commande, refus d'une adresse étrangère.
 */
final class CheckoutServiceAdresseTest extends KernelTestCase
{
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

    private function produit(): Product
    {
        return ProductFactory::createOne(['name' => 'Violon A', 'priceInCents' => 29900, 'stock' => 5, 'imageFilename' => 'violon.jpg']);
    }

    public function testLaCommandeContientLeSnapshotDeLAdresseChoisie(): void
    {
        $client = UserFactory::createOne();
        $adresse = AddressFactory::createOne([
            'owner' => $client, 'firstName' => 'Camille', 'lastName' => 'Dupont', 'company' => 'Quatuor',
            'line1' => '8, rue Haute', 'line2' => 'Bât. B', 'postalCode' => '1000', 'city' => 'Bruxelles', 'countryCode' => 'BE', 'phone' => '+32 2 123 45 67',
        ]);
        $this->cart->add($this->produit(), 1);

        $commande = $this->checkout->placeOrder($client, $adresse);
        $idCommande = $commande->getId();
        $this->em->clear();

        $snapshot = $this->em->find(Order::class, $idCommande)->getShippingAddress();
        self::assertNotNull($snapshot);
        self::assertSame(
            ['Camille', 'Dupont', 'Quatuor', '8, rue Haute', 'Bât. B', '1000', 'Bruxelles', 'BE', '+32 2 123 45 67'],
            [$snapshot->firstName, $snapshot->lastName, $snapshot->company, $snapshot->line1, $snapshot->line2, $snapshot->postalCode, $snapshot->city, $snapshot->countryCode, $snapshot->phone],
        );
    }

    public function testLeSnapshotResteFigeSiLAdresseChangeApresLaCommande(): void
    {
        $client = UserFactory::createOne();
        $adresse = AddressFactory::createOne(['owner' => $client, 'city' => 'Bruxelles']);
        $this->cart->add($this->produit(), 1);
        $idCommande = $this->checkout->placeOrder($client, $adresse)->getId();

        $adresse->setCity('Anvers');
        $this->em->flush();
        $this->em->clear();

        self::assertSame('Bruxelles', $this->em->find(Order::class, $idCommande)->getShippingAddress()->city);
    }

    public function testUneAdresseDUnAutreClientEstRefuseeSansEcritureNiPanierVide(): void
    {
        $client = UserFactory::createOne();
        $adresseEtrangere = AddressFactory::createOne(['owner' => UserFactory::createOne()]);
        $produit = $this->produit();
        $this->cart->add($produit, 2);

        try {
            $this->checkout->placeOrder($client, $adresseEtrangere);
            self::fail('Une CheckoutException était attendue.');
        } catch (CheckoutException $exception) {
            self::assertSame(CheckoutException::invalidAddress()->getMessage(), $exception->getMessage());
        }

        self::assertSame(0, $this->em->getRepository(Order::class)->count([]), 'Aucune commande ne doit être écrite.');
        $panier = $this->cart->getCart();
        self::assertFalse($panier->isEmpty(), 'Le panier ne doit pas être vidé.');
        self::assertSame(2, $panier->lines[0]->quantity);
    }

    public function testLeMessageDAdresseInvalideEstAffichableAuClient(): void
    {
        self::assertSame("L'adresse de livraison choisie n'est pas valide.", CheckoutException::invalidAddress()->getMessage());
    }
}
