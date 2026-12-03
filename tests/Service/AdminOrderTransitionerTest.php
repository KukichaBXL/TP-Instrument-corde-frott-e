<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Service\AdminOrderTransitioner;
use App\Tests\Support\PaiementTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AdminOrderTransitionerTest extends KernelTestCase
{
    use Factories;
    use PaiementTestTrait;
    use ResetDatabase;

    private AdminOrderTransitioner $transitioner;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->transitioner = self::getContainer()->get(AdminOrderTransitioner::class);
    }

    /**
     * @return iterable<string, array{OrderStatus, string, OrderStatus}>
     */
    public static function transitionsValides(): iterable
    {
        yield 'expédier une commande payée' => [OrderStatus::Paid, 'ship', OrderStatus::Shipped];
        yield 'annuler une commande en attente' => [OrderStatus::PendingPayment, 'cancel', OrderStatus::Cancelled];
        yield 'rembourser une commande payée' => [OrderStatus::Paid, 'refund', OrderStatus::Refunded];
        yield 'rembourser une commande expédiée' => [OrderStatus::Shipped, 'refund', OrderStatus::Refunded];
    }

    #[DataProvider('transitionsValides')]
    public function testTransitionValideSansEffetSurLeStockNiLEmail(OrderStatus $depart, string $transition, OrderStatus $attendu): void
    {
        $violon = $this->creerProduit('Violon A', 29900, 5);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2]], $depart);
        // Le stock du produit est celui du départ : withStatut() applique `pay` avec le contexte « fixtures ».
        $stockAvant = $this->stockEnBase($violon->getId());
        // Relecture : l identity map a été vidée, la commande doit être gérée à nouveau.
        $commande = $this->em()->find(Order::class, $commande->getId());
        $messagesAvant = \count(self::getContainer()->get('mailer.message_logger_listener')->getEvents()->getMessages());

        $resultat = $this->transitioner->apply($commande, $transition);

        self::assertTrue($resultat, 'La transition possible doit être appliquée.');
        self::assertSame($attendu, $this->statutEnBase($commande->getId()));
        self::assertSame($stockAvant, $this->stockEnBase($violon->getId()), 'Aucun effet sur le stock.');
        self::assertEmailCount($messagesAvant, null, 'Aucun email ne doit partir.');
    }

    public function testTransitionImpossibleRenvoieFalseEtLaisseLeStatut(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]], OrderStatus::PendingPayment);

        self::assertFalse($this->transitioner->apply($commande, 'ship'), 'Expédier une commande non payée est impossible.');
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()));
    }

    public function testTransitionImpossibleSurCommandeAnnulee(): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]], OrderStatus::Cancelled);

        self::assertFalse($this->transitioner->apply($commande, 'refund'));
        self::assertSame(OrderStatus::Cancelled, $this->statutEnBase($commande->getId()));
    }

    #[DataProvider('transitionsInterdites')]
    public function testTransitionHorsListeBlancheLeveUneException(string $transition): void
    {
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]], OrderStatus::PendingPayment);

        $this->expectException(\InvalidArgumentException::class);

        try {
            $this->transitioner->apply($commande, $transition);
        } finally {
            self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()), 'La commande ne doit pas bouger.');
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function transitionsInterdites(): iterable
    {
        yield 'pay' => ['pay'];
        yield 'checkout' => ['checkout'];
        yield 'inconnue' => ['inconnue'];
    }
}
