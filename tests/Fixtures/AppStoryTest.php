<?php

declare(strict_types=1);

namespace App\Tests\Fixtures;

use App\Entity\Address;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\StockMovement;
use App\Entity\User;
use App\Enum\Carrier;
use App\Enum\OrderStatus;
use App\Enum\StockMovementType;
use App\Factory\ProductFactory;
use App\Repository\AddressRepository;
use App\Story\AppStory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AppStoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    /**
     * Compte administrateur de démo fixé par l'utilisateur (2026-12-07) : il ne doit pas changer.
     */
    public function testLaStoryCreeLeCompteAdministrateurAdminAdminCom(): void
    {
        AppStory::load();

        $admin = self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => 'admin@admin.com']);

        self::assertInstanceOf(User::class, $admin, 'Le compte admin@admin.com doit exister après les fixtures.');
        self::assertContains('ROLE_ADMIN', $admin->getRoles());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($admin, 'Webdev2026'), 'Le mot de passe du compte admin de démo doit rester Webdev2026.');
    }

    public function testLeCarnetDAdressesDeDemoAUneAdresseParDefautParClientEtDeuxPourLeClientDeDemo(): void
    {
        AppStory::load();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $depot = self::getContainer()->get(AddressRepository::class);
        $clients = array_filter($em->getRepository(User::class)->findAll(), static fn (User $u): bool => !\in_array('ROLE_ADMIN', $u->getRoles(), true));

        self::assertCount(4, $clients, 'Le client de démo et trois autres clients.');
        foreach ($clients as $client) {
            $parDefaut = array_filter($depot->findByOwner($client), static fn (Address $a): bool => $a->isDefault());
            self::assertCount(1, $parDefaut, 'Exactement une adresse par défaut pour '.$client->getEmail());
            self::assertSame('client@exemple.test' === $client->getEmail() ? 2 : 1, $depot->countByOwner($client), 'Taille du carnet de '.$client->getEmail());
        }
    }

    public function testTousLesComptesDeDemoOntUneAdresseEmailVerifiee(): void
    {
        AppStory::load();

        $comptes = self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findAll();

        self::assertNotSame([], $comptes);
        foreach ($comptes as $compte) {
            self::assertTrue($compte->isVerified(), 'Le compte de démo '.$compte->getEmail().' doit être vérifié pour pouvoir commander.');
        }
    }

    public function testLeCompteAdministrateurDeDemoNALAucuneAdresse(): void
    {
        AppStory::load();

        $admin = self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => 'admin@admin.com']);

        self::assertSame(0, self::getContainer()->get(AddressRepository::class)->countByOwner($admin));
    }

    public function testLesCommandesDeDemoPortentLeSnapshotDeLAdresseParDefautDeLeurClient(): void
    {
        AppStory::load();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $depot = self::getContainer()->get(AddressRepository::class);
        $commandes = $em->getRepository(Order::class)->findAll();

        self::assertCount(6, $commandes);
        foreach ($commandes as $commande) {
            $snapshot = $commande->getShippingAddress();
            self::assertNotNull($snapshot, 'Chaque commande de démo doit avoir une adresse figée.');
            self::assertEquals($depot->findDefaultByOwner($commande->getCustomer())->toPostalAddress(), $snapshot);
        }
    }

    public function testLaStoryProduitLesSixStatuts(): void
    {
        AppStory::load();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $statuts = array_map(static fn (Order $o): string => $o->getStatus()->value, $em->getRepository(Order::class)->findAll());

        self::assertEqualsCanonicalizing(
            array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases()),
            array_values(array_unique($statuts)),
            'Les données de démo doivent couvrir les six statuts.',
        );
    }

    public function testLeChargementDecrementeLeStockDesCommandesPayeesEtExpedieesEtRemetEnStockLaRemboursee(): void
    {
        AppStory::load();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $catalogue = ProductFactory::catalogue();
        $stock = static fn (int $i): int => $em->getRepository(Product::class)->findOneBy(['name' => $catalogue[$i]['name']])->getStock();

        // Commandes payées et expédiée : stock initial diminué des quantités.
        self::assertSame(0, $stock(5), 'Commande payée : 1 - 1.');
        self::assertSame(0, $stock(9), 'Commande payée : 1 - 1.');
        self::assertSame(0, $stock(3), 'Commande expédiée : 1 - 1.');
        self::assertSame(27, $stock(12), 'Commande expédiée : 30 - 3.');

        // Commande remboursée : vendue puis remise en stock (mouvement `refund_restock`), stock initial retrouvé.
        self::assertSame(20, $stock(13), 'Commande remboursée : 20 - 2 + 2.');
        self::assertSame(12, $stock(14), 'Commande remboursée : 12 - 1 + 1.');

        // Paniers, commande en attente et annulée : stock intact.
        self::assertSame(1, $stock(0), 'Panier : stock inchangé.');
        self::assertSame(5, $stock(11), 'Panier : stock inchangé.');
        self::assertSame(1, $stock(1), 'En attente : stock inchangé.');
        self::assertSame(1, $stock(7), 'Annulée : stock inchangé.');

        self::assertEmailCount(0);
    }

    public function testLaSelectionDExceptionCompteAuMoinsTroisPiecesEnStock(): void
    {
        AppStory::load();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $selection = $em->getRepository(Product::class)->findFeatured(10);

        self::assertGreaterThanOrEqual(3, \count($selection), 'La sélection de démo doit contenir au moins 3 pièces en stock.');
    }

    public function testChaqueImageDuCatalogueExisteEtEstUnique(): void
    {
        $racine = self::getContainer()->getParameter('kernel.project_dir');
        $images = array_column(ProductFactory::catalogue(), 'image');

        foreach ($images as $image) {
            self::assertFileExists($racine.'/fixtures/images/'.$image, 'Image absente : '.$image);
        }
        self::assertCount(\count($images), array_unique($images), 'Chaque produit doit avoir sa propre photo.');
        self::assertCount(15, $images);
    }

    public function testLesPhotosDesInstrumentsEtArchetsCorrespondentAuLuthier(): void
    {
        $racine = self::getContainer()->getParameter('kernel.project_dir');
        /** @var list<array{fichier: string, auteur: string}> $credits */
        $credits = json_decode((string) file_get_contents($racine.'/assets/images/credits.json'), true, 512, \JSON_THROW_ON_ERROR);
        $auteurs = [];
        foreach ($credits as $credit) {
            $auteurs[$credit['fichier']] = $credit['auteur'];
        }

        $noms = ['Gemünder', 'Pique', 'Testore', 'Banks', 'Plumerel', 'Voirin', 'Lamy', 'Dodd'];
        $catalogue = ProductFactory::catalogue();

        foreach (\array_slice($catalogue, 0, 11, true) as $index => $fiche) {
            $nom = array_values(array_filter($noms, static fn (string $n): bool => str_contains($fiche['maker'] ?? '', $n)));
            self::assertCount(1, $nom, \sprintf('Fiche %d : luthier non reconnu (%s).', $index, $fiche['maker'] ?? 'aucun'));
            self::assertStringContainsString($nom[0], $auteurs['fixtures/images/'.$fiche['image']] ?? '', \sprintf('Fiche %d : la photo ne correspond pas au luthier.', $index));
        }
    }

    public function testLeCatalogueNeContientAucunNomFictifDeLAncienCatalogue(): void
    {
        $texte = json_encode(ProductFactory::catalogue(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);

        foreach (['Marest-Valclair', 'Corvelle', 'Belcastri', 'Morgenthal', 'Saint-Aubrac', 'Brévannes', 'Valmontier', 'Orvanne', 'Delorme-Rives'] as $nom) {
            self::assertStringNotContainsString($nom, $texte, 'Nom fictif de l\'ancien catalogue : '.$nom);
        }
    }

    public function testChaqueProduitDeDemoPorteSesChampsEditoriaux(): void
    {
        AppStory::load();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $catalogue = ProductFactory::catalogue();
        $testore = $em->getRepository(Product::class)->findOneBy(['name' => $catalogue[2]['name']]);

        self::assertSame('Carlo Antonio Testore', $testore->getMaker());
        self::assertSame(1737, $testore->getYearMade());
        self::assertTrue($testore->hasCertificate());
        self::assertTrue($testore->isFeatured());
        self::assertSame('met-504514-violon.jpg', $testore->getImageFilename());
        self::assertCount(5, $testore->getIncludedServicesList());
    }

    public function testLesCommandesExpedieesDeDemoOntUnTransporteurUnSuiviEtUneDate(): void
    {
        AppStory::load();

        $expediees = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->findBy(['status' => OrderStatus::Shipped]);

        self::assertNotSame([], $expediees);
        foreach ($expediees as $commande) {
            self::assertInstanceOf(Carrier::class, $commande->getShippingCarrier());
            self::assertNotSame('', trim((string) $commande->getTrackingNumber()), 'Le suivi est obligatoire pour ce transporteur.');
            self::assertNotNull($commande->getPaidAt());
            self::assertNotNull($commande->getShippedAt());
        }
    }

    public function testLaCommandeRembourseeDeDemoPorteUneVenteSuivieDUneRemiseEnStockEtSonMotif(): void
    {
        AppStory::load();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $remboursee = $em->getRepository(Order::class)->findOneBy(['status' => OrderStatus::Refunded]);

        self::assertNotNull($remboursee->getRefundedAt());
        self::assertNotNull($remboursee->getRefundReason(), 'Le motif de démonstration doit être enregistré.');
        $mouvements = $em->getRepository(StockMovement::class)->findBy(['relatedOrder' => $remboursee], ['id' => 'ASC']);
        $types = array_map(static fn (StockMovement $m): StockMovementType => $m->getType(), $mouvements);
        self::assertSame(
            [StockMovementType::Sale, StockMovementType::Sale, StockMovementType::RefundRestock, StockMovementType::RefundRestock],
            $types,
            'Deux lignes : deux ventes puis deux remises en stock.',
        );
        foreach ($remboursee->getItems() as $ligne) {
            $quantites = array_map(
                static fn (StockMovement $m): int => $m->getQuantity(),
                array_filter($mouvements, static fn (StockMovement $m): bool => $m->getProduct()?->getId()->equals($ligne->getProduct()->getId()) ?? false),
            );
            self::assertSame(0, array_sum($quantites), 'Vente et remise en stock se compensent pour '.$ligne->getProductName());
        }
    }

    public function testLeChargementDesFixturesNEnvoieAucunEmailEtNeTouchePasLesAutresCommandes(): void
    {
        AppStory::load();

        self::assertEmailCount(0);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        foreach ($em->getRepository(Order::class)->findBy(['status' => OrderStatus::Cancelled]) as $annulee) {
            self::assertNotNull($annulee->getCancelledAt());
            self::assertNull($annulee->getShippingCarrier());
        }
        foreach ($em->getRepository(Order::class)->findBy(['status' => OrderStatus::Paid]) as $payee) {
            self::assertNotNull($payee->getPaidAt());
            self::assertNull($payee->getShippedAt());
        }
    }
}
