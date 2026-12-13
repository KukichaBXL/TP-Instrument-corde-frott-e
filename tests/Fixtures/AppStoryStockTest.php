<?php

declare(strict_types=1);

namespace App\Tests\Fixtures;

use App\Entity\Product;
use App\Entity\StockMovement;
use App\Entity\User;
use App\Enum\StockMovementType;
use App\Story\AppStory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Cohérence stock / journal après le chargement des fixtures de démo (ADR 0008 lot 3).
 */
final class AppStoryStockTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLeStockDeChaqueProduitEstLaSommeDeSesMouvements(): void
    {
        AppStory::load();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        $produits = $em->getRepository(Product::class)->findAll();
        self::assertNotSame([], $produits);
        foreach ($produits as $produit) {
            $somme = array_sum(array_map(
                static fn (StockMovement $m): int => $m->getQuantity(),
                $em->getRepository(StockMovement::class)->findBy(['product' => $produit->getId()]),
            ));
            self::assertSame($produit->getStock(), $somme, 'Stock ≠ somme des mouvements pour « '.$produit->getName().' ».');
        }
    }

    public function testChaqueMouvementPorteUnStockResultantCoherentAvecLeStockActuelDuDernier(): void
    {
        AppStory::load();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        foreach ($em->getRepository(Product::class)->findAll() as $produit) {
            $mouvements = $em->getRepository(StockMovement::class)->findBy(['product' => $produit->getId()], ['id' => 'ASC']);
            $courant = 0;
            foreach ($mouvements as $mouvement) {
                $courant += $mouvement->getQuantity();
                self::assertSame($courant, $mouvement->getStockAfter(), 'stock_after incohérent pour « '.$produit->getName().' ».');
            }
        }
    }

    public function testLesCommandesPayeesDeDemoOntGenereDesVentesEtLesProduitsEnStockUnMouvementInitial(): void
    {
        AppStory::load();
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $ventes = $em->getRepository(StockMovement::class)->findBy(['type' => StockMovementType::Sale]);
        $initiaux = $em->getRepository(StockMovement::class)->findBy(['type' => StockMovementType::Initial]);

        self::assertNotSame([], $ventes, 'Les commandes payées, expédiées et remboursées de démo doivent avoir généré des ventes.');
        self::assertCount(15, $initiaux, 'Un mouvement initial par produit du catalogue (tous en stock au départ).');
    }

    public function testLeCompteAdministrateurResteIntactAvecLeJournalDeStock(): void
    {
        AppStory::load();
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $admin = $em->getRepository(User::class)->findOneBy(['email' => 'admin@admin.com']);

        self::assertInstanceOf(User::class, $admin);
        self::assertContains('ROLE_ADMIN', $admin->getRoles());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($admin, 'Webdev2026'));
    }
}
