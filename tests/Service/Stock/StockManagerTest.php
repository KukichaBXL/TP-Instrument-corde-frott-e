<?php

declare(strict_types=1);

namespace App\Tests\Service\Stock;

use App\Dto\Admin\StockAdjustment;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\StockMovement;
use App\Entity\User;
use App\Enum\InstrumentCategory;
use App\Enum\OrderStatus;
use App\Enum\StockAdjustmentReason;
use App\Enum\StockMovementType;
use App\Factory\UserFactory;
use App\Service\Stock\StockAdjustmentOutcome;
use App\Service\Stock\StockManager;
use App\Tests\Support\PaiementTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class StockManagerTest extends KernelTestCase
{
    use Factories;
    use PaiementTestTrait;
    use ResetDatabase;

    private function manager(): StockManager
    {
        return self::getContainer()->get(StockManager::class);
    }

    /** @return list<StockMovement> mouvements du produit, du plus ancien au plus récent */
    private function mouvements(Product $produit): array
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(StockMovement::class)->findBy(['product' => $produit->getId()], ['id' => 'ASC']);
    }

    private function admin(): User
    {
        return UserFactory::new()->admin()->create();
    }

    public function testRecordInitialJournaliseLeStockSaisiSansLeModifier(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        // Persisté à stock 0 : le listener ne journalise rien ; le stock saisi ensuite est journalisé à la main.
        $produit = (new Product())->setName('Alto')->setCategory(InstrumentCategory::Viola)->setStock(0);
        $em->persist($produit);
        $em->flush();
        $produit->setStock(4);

        $this->manager()->recordInitial($produit);
        $em->flush();

        self::assertSame(4, $produit->getStock(), 'recordInitial ne doit pas toucher au stock.');
        $mouvements = $em->getRepository(StockMovement::class)->findAll();
        self::assertCount(1, $mouvements);
        self::assertSame(StockMovementType::Initial, $mouvements[0]->getType());
        self::assertSame(4, $mouvements[0]->getQuantity());
        self::assertSame(4, $mouvements[0]->getStockAfter());
    }

    public function testRecordInitialNeFaitRienPourUnStockNul(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $produit = (new Product())->setName('Alto')->setCategory(InstrumentCategory::Viola)->setStock(0);
        $em->persist($produit);

        $this->manager()->recordInitial($produit);
        $em->flush();

        self::assertSame([], $em->getRepository(StockMovement::class)->findAll());
    }

    public function testRecordSaleDecrementeLeStockEtCreeUnMouvementParLigne(): void
    {
        self::bootKernel();
        $violon = $this->creerProduit('Violon', 10000, 5);
        $alto = $this->creerProduit('Alto', 20000, 3);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2], [$alto, 3]]);

        $this->manager()->recordSale($commande);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        self::assertSame(3, $violon->getStock());
        self::assertSame(0, $alto->getStock());
        $ventes = array_values(array_filter($this->mouvements($violon), static fn (StockMovement $m): bool => StockMovementType::Sale === $m->getType()));
        self::assertCount(1, $ventes);
        self::assertSame(-2, $ventes[0]->getQuantity());
        self::assertSame(3, $ventes[0]->getStockAfter());
        self::assertSame($commande->getId()->toRfc4122(), $ventes[0]->getRelatedOrder()?->getId()->toRfc4122());
    }

    public function testRecordSaleIgnoreLesLignesDontLeProduitEstSupprime(): void
    {
        self::bootKernel();
        $violon = $this->creerProduit('Violon', 10000, 5);
        $commandeId = $this->creerCommande(UserFactory::createOne(), [[$violon, 1]])->getId();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->remove($em->find(Product::class, $violon->getId()));
        $em->flush();
        $em->clear();
        $commande = $em->find(Order::class, $commandeId);

        $this->manager()->recordSale($commande);
        $em->flush();

        $ventes = $em->getRepository(StockMovement::class)->findBy(['type' => StockMovementType::Sale]);
        self::assertSame([], $ventes, 'Une ligne sans produit ne retire rien et ne journalise rien.');
    }

    public function testLHistoriqueSurvitALaSuppressionDuProduitAvecSonNom(): void
    {
        self::bootKernel();
        $violon = $this->creerProduit('Violon historique', 10000, 5);
        $id = $violon->getId();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->remove($em->find(Product::class, $id));
        $em->flush();
        $em->clear();

        $mouvements = $em->getRepository(StockMovement::class)->findAll();
        self::assertCount(1, $mouvements, 'Le mouvement initial doit survivre (ON DELETE SET NULL).');
        self::assertNull($mouvements[0]->getProduct());
        self::assertSame('Violon historique', $mouvements[0]->getProductName());
    }

    public function testRestockOrderRemetLesQuantitesEnStockAvecUnMouvementPositif(): void
    {
        self::bootKernel();
        $violon = $this->creerProduit('Violon', 10000, 5);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2]], OrderStatus::Paid);
        $stockApresPaiement = $violon->getStock();

        $this->manager()->restockOrder($commande);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        self::assertSame($stockApresPaiement + 2, $violon->getStock());
        $remises = array_values(array_filter($this->mouvements($violon), static fn (StockMovement $m): bool => StockMovementType::RefundRestock === $m->getType()));
        self::assertCount(1, $remises);
        self::assertSame(2, $remises[0]->getQuantity());
        self::assertSame($stockApresPaiement + 2, $remises[0]->getStockAfter());
    }

    public function testRestockOrderVerrouilleLesProduitsSansVerrouPrealable(): void
    {
        self::bootKernel();
        $violon = $this->creerProduit('Violon', 10000, 5);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2]], OrderStatus::Paid);
        $em = self::getContainer()->get(EntityManagerInterface::class);

        // Valeur en base modifiée hors de l'unité de travail : seule une relecture verrouillée la voit.
        $em->getConnection()->executeStatement('UPDATE product SET stock = 40 WHERE id = ?', [$violon->getId()->toBinary()]);

        // Transaction ouverte par l'appelant, mais sans verrou préalable sur les produits.
        $em->wrapInTransaction(function () use ($commande): void {
            $this->manager()->restockOrder($commande);
        });

        self::assertSame(42, $this->stockEnBase($violon->getId()), 'Le produit a été relu (verrou + refresh) avant la remise en stock.');
    }

    public function testRestockOrderIgnoreLesProduitsSupprimes(): void
    {
        self::bootKernel();
        $violon = $this->creerProduit('Violon', 10000, 5);
        $archet = $this->creerProduit('Archet', 2000, 5);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 1], [$archet, 1]], OrderStatus::Paid);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement('DELETE FROM product WHERE id = ?', [$violon->getId()->toBinary()]);

        $em->wrapInTransaction(function () use ($commande): void {
            $this->manager()->restockOrder($commande);
        });

        self::assertSame(5, $this->stockEnBase($archet->getId()));
    }

    public function testAdjustAjouteUneVariationPositiveEtJournalise(): void
    {
        self::bootKernel();
        $produit = $this->creerProduit('Violon', 10000, 5);
        $auteur = $this->admin();

        $issue = $this->manager()->adjust($produit, new StockAdjustment(4, StockAdjustmentReason::Reception, ' Livraison '), $auteur);

        self::assertSame(StockAdjustmentOutcome::Applied, $issue);
        self::assertSame(9, $this->stockEnBase($produit->getId()));
        $dernier = array_last($this->mouvements($produit));
        self::assertSame(StockMovementType::Adjustment, $dernier->getType());
        self::assertSame(4, $dernier->getQuantity());
        self::assertSame(9, $dernier->getStockAfter());
        self::assertSame(StockAdjustmentReason::Reception, $dernier->getReason());
        self::assertSame('Livraison', $dernier->getComment(), 'Le commentaire doit être nettoyé.');
        self::assertSame($auteur->getEmail(), $dernier->getAuthor()?->getEmail());
    }

    public function testAdjustAccepteUneVariationNegative(): void
    {
        self::bootKernel();
        $produit = $this->creerProduit('Violon', 10000, 5);

        $issue = $this->manager()->adjust($produit, new StockAdjustment(-5, StockAdjustmentReason::Damage), $this->admin());

        self::assertSame(StockAdjustmentOutcome::Applied, $issue);
        self::assertSame(0, $this->stockEnBase($produit->getId()), 'Descendre exactement à zéro est permis.');
    }

    public function testAdjustRefuseUnStockNegatifSansRienEnregistrer(): void
    {
        self::bootKernel();
        $produit = $this->creerProduit('Violon', 10000, 2);
        $avant = \count($this->mouvements($produit));

        $issue = $this->manager()->adjust($produit, new StockAdjustment(-3, StockAdjustmentReason::Inventory), $this->admin());

        self::assertSame(StockAdjustmentOutcome::WouldBeNegative, $issue);
        self::assertSame(2, $this->stockEnBase($produit->getId()));
        self::assertCount($avant, $this->mouvements($produit), 'Aucun mouvement ne doit être créé lors d\'un refus.');
    }

    public function testAdjustRefuseUnStockSuperieurA100000(): void
    {
        self::bootKernel();
        $produit = $this->creerProduit('Violon', 10000, 5);

        $issue = $this->manager()->adjust($produit, new StockAdjustment(100000, StockAdjustmentReason::Reception), $this->admin());

        self::assertSame(StockAdjustmentOutcome::ExceedsMaximum, $issue);
        self::assertSame(5, $this->stockEnBase($produit->getId()));
    }

    public function testAdjustAccepteExactementLeStockMaximal(): void
    {
        self::bootKernel();
        $produit = $this->creerProduit('Violon', 10000, 5);

        $issue = $this->manager()->adjust($produit, new StockAdjustment(99995, StockAdjustmentReason::Reception), $this->admin());

        self::assertSame(StockAdjustmentOutcome::Applied, $issue);
        self::assertSame(100000, $this->stockEnBase($produit->getId()));
    }

    public function testAdjustSurUnProduitSupprimeRetourneProductGone(): void
    {
        self::bootKernel();
        $produit = $this->creerProduit('Violon', 10000, 5);
        $fantome = (new Product())->setName('Fantôme')->setStock(3); // jamais persisté : absent de la base

        $issue = $this->manager()->adjust($fantome, new StockAdjustment(1, StockAdjustmentReason::Reception), $this->admin());

        self::assertSame(StockAdjustmentOutcome::ProductGone, $issue);
        self::assertSame(5, $this->stockEnBase($produit->getId()));
    }

    public function testAdjustMotifAutreSansCommentaireEstRefuseParLaValidationDuDto(): void
    {
        // La règle est portée par le DTO (voir StockAdjustmentTest) : le service ne reçoit jamais un DTO invalide.
        self::bootKernel();
        $violations = self::getContainer()->get('validator')->validate(new StockAdjustment(1, StockAdjustmentReason::Other, null));

        self::assertGreaterThan(0, \count($violations), 'Le motif « Autre » sans commentaire doit être invalide.');
    }

    public function testLeStockEstToujoursLaSommeDesMouvementsApresUneSuiteDOperations(): void
    {
        self::bootKernel();
        $produit = $this->creerProduit('Violon', 10000, 6);
        $commande = $this->creerCommande(UserFactory::createOne(), [[$produit, 2]]);
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $this->manager()->recordSale($commande);
        $em->flush();
        $admin = $this->admin();
        $this->manager()->adjust($produit, new StockAdjustment(5, StockAdjustmentReason::Reception), $admin);
        $this->manager()->adjust($produit, new StockAdjustment(-1, StockAdjustmentReason::Damage), $admin);

        $somme = array_sum(array_map(static fn (StockMovement $m): int => $m->getQuantity(), $this->mouvements($produit)));
        self::assertSame($this->stockEnBase($produit->getId()), $somme, 'Stock = somme des mouvements.');
        self::assertSame(8, $somme);
    }
}
