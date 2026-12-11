<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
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

final class CheckoutServiceTest extends KernelTestCase
{
    use AdresseTestTrait;
    use Factories;
    use ResetDatabase;

    private CheckoutService $checkout;
    private CartService $cart;
    private EntityManagerInterface $em;
    private Session $session;

    protected function setUp(): void
    {
        self::bootKernel();
        $conteneur = self::getContainer();

        $this->session = new Session(new MockArraySessionStorage());
        $requete = new Request();
        $requete->setSession($this->session);
        $conteneur->get(RequestStack::class)->push($requete);

        $this->checkout = $conteneur->get(CheckoutService::class);
        $this->cart = $conteneur->get(CartService::class);
        $this->em = $conteneur->get(EntityManagerInterface::class);
    }

    private function produit(string $nom, int $prixEnCentimes, int $stock): Product
    {
        return ProductFactory::createOne([
            'name' => $nom,
            'priceInCents' => $prixEnCentimes,
            'stock' => $stock,
            'imageFilename' => 'violon.jpg',
        ]);
    }

    private function passerCommande(User $client): Order
    {
        return $this->checkout->placeOrder($client, self::carnet($client));
    }

    private function client(): User
    {
        return UserFactory::createOne();
    }

    private function nombreDeCommandes(): int
    {
        return $this->em->getRepository(Order::class)->count([]);
    }

    private function nombreDeLignes(): int
    {
        return $this->em->getRepository(OrderItem::class)->count([]);
    }

    public function testLaCommandeEstCreeeEnAttenteDePaiementPourLeClient(): void
    {
        $client = $this->client();
        $violon = $this->produit('Violon A', 29900, 5);
        $archet = $this->produit('Archet B', 1999, 5);
        $this->cart->add($violon, 1);
        $this->cart->add($archet, 2);

        $commande = $this->passerCommande($client);
        $idCommande = $commande->getId();
        $idClient = $client->getId();
        $this->em->clear();

        $enBase = $this->em->getRepository(Order::class)->find($idCommande);
        self::assertNotNull($enBase, 'La commande doit être persistée.');
        self::assertSame(OrderStatus::PendingPayment, $enBase->getStatus(), 'Une commande du site naît en pending_payment.');
        self::assertTrue($enBase->getCustomer()->getId()->equals($idClient), 'La commande doit être rattachée au client.');
        self::assertCount(2, $enBase->getItems(), 'Une ligne par produit.');
    }

    public function testLeTotalEstExactEnCentimes(): void
    {
        $this->cart->add($this->produit('Violon A', 29900, 5), 1);
        $this->cart->add($this->produit('Archet B', 1999, 5), 3);

        $commande = $this->passerCommande($this->client());

        self::assertSame(35897, $commande->getTotalInCents(), 'Le total doit être la somme exacte des lignes en centimes (29900 + 3 x 1999).');
    }

    public function testLeSnapshotResteFigeApresModificationDuProduit(): void
    {
        $produit = $this->produit('Violon A', 29900, 5);
        $this->cart->add($produit, 2);

        $commande = $this->passerCommande($this->client());
        $idCommande = $commande->getId();

        $produit->setName('Violon renommé')->setPriceInCents(99999);
        $this->em->flush();
        $this->em->clear();

        $ligne = $this->em->getRepository(Order::class)->find($idCommande)->getItems()->first();
        self::assertSame('Violon A', $ligne->getProductName(), "Le nom doit rester celui de l'achat.");
        self::assertSame('violon.jpg', $ligne->getProductImage(), "L'image doit être copiée.");
        self::assertSame(29900, $ligne->getUnitPriceInCents(), "Le prix unitaire doit rester celui de l'achat.");
        self::assertSame(59800, $ligne->getLineTotalInCents());
    }

    public function testLePanierEstVideApresSucces(): void
    {
        $this->cart->add($this->produit('Violon A', 29900, 5), 1);

        $this->passerCommande($this->client());

        self::assertTrue($this->cart->getCart()->isEmpty(), 'Le panier doit être vidé après la commande.');
    }

    public function testUnPanierVideLeveUneExceptionSansEcriture(): void
    {
        try {
            $this->passerCommande($this->client());
            self::fail('Une CheckoutException était attendue.');
        } catch (CheckoutException) {
        }

        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être écrite.');
        self::assertSame(0, $this->nombreDeLignes(), 'Aucune ligne ne doit être écrite.');
    }

    public function testUnStockInsuffisantLeveUneExceptionSansEcritureEtCorrigeLePanier(): void
    {
        $produit = $this->produit('Violon A', 29900, 5);
        $this->cart->add($produit, 4);
        $produit->setStock(2);
        $this->em->flush();

        try {
            $this->passerCommande($this->client());
            self::fail('Une CheckoutException (panier ajusté) était attendue.');
        } catch (CheckoutException) {
        }

        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être écrite.');
        self::assertSame(0, $this->nombreDeLignes(), 'Aucune ligne ne doit être écrite.');
        $cart = $this->cart->getCart();
        self::assertSame(2, $cart->lines[0]->quantity, 'Le panier doit être plafonné au stock en session.');
        self::assertFalse($cart->adjusted, 'Le panier corrigé ne doit plus être signalé comme ajusté.');
    }

    public function testLeStockNEstPasDecrementeAuCheckout(): void
    {
        $produit = $this->produit('Violon A', 29900, 5);
        $idProduit = $produit->getId();
        $this->cart->add($produit, 3);

        $this->passerCommande($this->client());
        $this->em->clear();

        self::assertSame(5, $this->em->getRepository(Product::class)->find($idProduit)->getStock(), "Le stock ne doit être décrémenté qu'au paiement.");
    }
}
