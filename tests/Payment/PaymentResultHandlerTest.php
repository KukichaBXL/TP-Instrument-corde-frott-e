<?php

declare(strict_types=1);

namespace App\Tests\Payment;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentResult;
use App\Payment\PaymentResultHandler;
use App\Tests\Support\PaiementTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\Event\MessageEvent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PaymentResultHandlerTest extends KernelTestCase
{
    use Factories;
    use PaiementTestTrait;
    use ResetDatabase;

    private PaymentResultHandler $handler;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->handler = self::getContainer()->get(PaymentResultHandler::class);
    }

    public function testSuccesPayeLaCommandeDecrementeLesStocksEtEnvoieUnEmail(): void
    {
        $violon = $this->creerProduit('Violon A', 29900, 5);
        $archet = $this->creerProduit('Archet B', 1999, 10);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2], [$archet, 3]]);

        $issue = $this->handler->handle($commande, PaymentResult::Success);

        self::assertSame(PaymentOutcome::Paid, $issue);
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande->getId()));
        self::assertSame(3, $this->stockEnBase($violon->getId()), 'Le stock du violon doit baisser de 2.');
        self::assertSame(7, $this->stockEnBase($archet->getId()), 'Le stock de l\'archet doit baisser de 3.');
        self::assertEmailCount(1);
    }

    public function testEchecNeChangeRienEtNEnvoieAucunEmail(): void
    {
        $violon = $this->creerProduit();
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2]]);

        $issue = $this->handler->handle($commande, PaymentResult::Failure);

        self::assertSame(PaymentOutcome::Failed, $issue);
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()));
        self::assertSame(5, $this->stockEnBase($violon->getId()));
        self::assertEmailCount(0);
    }

    public function testAbandonAnnuleLaCommandeSansToucherAuStock(): void
    {
        $violon = $this->creerProduit();
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2]]);

        $issue = $this->handler->handle($commande, PaymentResult::Abandon);

        self::assertSame(PaymentOutcome::Cancelled, $issue);
        self::assertSame(OrderStatus::Cancelled, $this->statutEnBase($commande->getId()));
        self::assertSame(5, $this->stockEnBase($violon->getId()));
        // ADR 0008 : l'abandon envoie un email d'annulation (et lui seul).
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailHeaderSame($email, 'to', $commande->getCustomer()->getEmail());
        self::assertEmailHeaderSame($email, 'subject', 'Votre commande du '.$commande->getCreatedAt()->format('d/m/Y').' a été annulée');
    }

    public function testStockInsuffisantRefuseTouteLaCommandeSansDecrementer(): void
    {
        $violon = $this->creerProduit('Violon A', 29900, 5);
        $archet = $this->creerProduit('Archet B', 1999, 10);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2], [$archet, 3]]);
        $archet->setStock(1);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $issue = $this->handler->handle($commande, PaymentResult::Success);

        self::assertSame(PaymentOutcome::OutOfStock, $issue);
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()));
        self::assertSame(5, $this->stockEnBase($violon->getId()), 'Aucune ligne ne doit être décrémentée.');
        self::assertSame(1, $this->stockEnBase($archet->getId()));
        self::assertEmailCount(0);
    }

    public function testProduitSupprimeDonneStockInsuffisant(): void
    {
        $violon = $this->creerProduit();
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 1]]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->remove($violon);
        $em->flush();
        $em->clear();
        $commande = $em->find(Order::class, $commande->getId());

        $issue = $this->handler->handle($commande, PaymentResult::Success);

        self::assertSame(PaymentOutcome::OutOfStock, $issue, 'Une ligne sans produit ne peut pas être payée.');
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()));
        self::assertEmailCount(0);
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsNonPayables(): iterable
    {
        yield 'payée' => [OrderStatus::Paid];
        yield 'annulée' => [OrderStatus::Cancelled];
        yield 'expédiée' => [OrderStatus::Shipped];
    }

    #[DataProvider('statutsNonPayables')]
    public function testUneCommandeNonEnAttenteEstNonPayable(OrderStatus $statut): void
    {
        $violon = $this->creerProduit();
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 1]], $statut);
        // Les fixtures décrémentent le stock des commandes déjà payées : on relève le stock de départ.
        $stockInitial = $this->stockEnBase($violon->getId());
        $commande = $this->em()->find(Order::class, $commande->getId());

        $issue = $this->handler->handle($commande, PaymentResult::Success);

        self::assertSame(PaymentOutcome::NotPayable, $issue);
        self::assertSame($statut, $this->statutEnBase($commande->getId()));
        self::assertSame($stockInitial, $this->stockEnBase($violon->getId()), 'Aucun décrément supplémentaire.');
        self::assertEmailCount(0);
    }

    public function testDeuxSuccesSuccessifsNeDecremententQuUneFoisEtNEnvoientQuUnEmail(): void
    {
        $violon = $this->creerProduit();
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2]]);

        $premiere = $this->handler->handle($commande, PaymentResult::Success);
        $seconde = $this->handler->handle($commande, PaymentResult::Success);

        self::assertSame(PaymentOutcome::Paid, $premiere);
        self::assertSame(PaymentOutcome::NotPayable, $seconde, 'Le rejeu doit être refusé.');
        self::assertSame(3, $this->stockEnBase($violon->getId()), 'Un seul décrément.');
        self::assertEmailCount(1);
    }

    public function testLEmailPartApresLeCommit(): void
    {
        $transactionActive = [];
        self::getContainer()->get(EventDispatcherInterface::class)->addListener(
            MessageEvent::class,
            static function () use (&$transactionActive): void {
                $transactionActive[] = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->isTransactionActive();
            },
        );
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]]);

        $this->handler->handle($commande, PaymentResult::Success);

        self::assertNotEmpty($transactionActive, 'Un email doit avoir été envoyé.');
        self::assertNotContains(true, $transactionActive, "L'email ne doit jamais partir pendant la transaction.");
    }

    public function testSeuleLaCommandePayeeDeclencheUnEmail(): void
    {
        $perdante = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit('Rare', 1000, 5), 9]]);
        $gagnante = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit('Autre', 1000, 5), 1]]);

        $this->handler->handle($perdante, PaymentResult::Success);
        $this->handler->handle($gagnante, PaymentResult::Success);

        self::assertEmailCount(1, null, 'Un refus ne doit laisser aucun email en attente pour le paiement suivant.');
    }
}
