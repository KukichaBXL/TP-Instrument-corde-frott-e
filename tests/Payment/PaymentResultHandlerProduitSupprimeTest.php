<?php

declare(strict_types=1);

namespace App\Tests\Payment;

use App\Entity\OrderItem;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentResult;
use App\Payment\PaymentResultHandler;
use App\Tests\Support\PaiementTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Régression B2 (audit étape 10) : un produit supprimé pendant le paiement ne doit pas passer le contrôle de stock.
 */
final class PaymentResultHandlerProduitSupprimeTest extends KernelTestCase
{
    use Factories;
    use PaiementTestTrait;
    use ResetDatabase;

    public function testProduitSupprimeEnBaseAlorsQueLEntiteEstChargeeDonneRuptureDeStock(): void
    {
        self::bootKernel();
        $violon = $this->creerProduit('Violon supprimé', 29900, 5);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2]]);
        $commandeId = $commande->getId();
        $em = self::getContainer()->get(EntityManagerInterface::class);

        // Suppression directe en base (autre processus) : l'entité Product reste chargée en mémoire avec son stock.
        $table = $em->getClassMetadata(Product::class)->getTableName();
        $em->getConnection()->executeStatement(
            \sprintf('DELETE FROM `%s` WHERE id = :id', $table),
            ['id' => $violon->getId()->toBinary()],
        );
        self::assertSame(5, $violon->getStock(), 'Pré-requis : l\'entité chargée garde son ancien stock.');

        $issue = self::getContainer()->get(PaymentResultHandler::class)->handle($commande, PaymentResult::Success);

        self::assertSame(PaymentOutcome::OutOfStock, $issue, 'Un produit supprimé doit être traité comme une rupture.');
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commandeId), 'La commande doit rester en attente de paiement.');
        self::assertEmailCount(0, null, 'Aucun email pour un paiement refusé.');
        $ligne = $this->em()->getRepository(OrderItem::class)->findOneBy([]);
        self::assertNull($ligne->getProduct(), 'La ligne perd son produit (SET NULL) mais garde son snapshot.');
        self::assertSame('Violon supprimé', $ligne->getProductName());
    }
}
