<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Product;
use App\Entity\StockMovement;
use App\Enum\StockAdjustmentReason;
use App\Enum\StockMovementType;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\PaiementTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Écrans du back-office liés au stock (ADR 0008 lot 3) : ajustement, journal, historique, filtre, tableau de bord.
 */
final class AdminStockTest extends WebTestCase
{
    use Factories;
    use PaiementTestTrait;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function connecterAdmin(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());
    }

    private function urlAjustement(Product $produit): string
    {
        return '/admin/product/'.$produit->getId()->toRfc4122().'/ajuster-stock';
    }

    /** @return list<StockMovement> */
    private function mouvementsDe(Product $produit): array
    {
        return $this->em()->getRepository(StockMovement::class)->findBy(['product' => $produit->getId()], ['id' => 'ASC']);
    }

    public function testLaPageDAjustementAfficheLeStockActuel(): void
    {
        $produit = ProductFactory::createOne(['name' => 'Violon', 'stock' => 5]);
        $this->connecterAdmin();

        $this->client->request('GET', $this->urlAjustement($produit));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-indicator="stock-actuel"]', '5');
        self::assertSelectorExists('form select');
    }

    public function testUnAjustementValideMetAJourLeStockEtCreeLeMouvement(): void
    {
        $produit = ProductFactory::createOne(['name' => 'Violon', 'stock' => 5]);
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlAjustement($produit));
        $formulaire = $crawler->filter('form[name="stock_adjustment_form"]')->form([
            'stock_adjustment_form[delta]' => '3',
            'stock_adjustment_form[reason]' => StockAdjustmentReason::Reception->value,
            'stock_adjustment_form[comment]' => 'Nouvel arrivage',
        ]);
        $this->client->submit($formulaire);

        self::assertResponseRedirects();
        self::assertSame(8, $this->stockEnBase($produit->getId()));
        $dernier = array_last($this->mouvementsDe($produit));
        self::assertSame(StockMovementType::Adjustment, $dernier->getType());
        self::assertSame(3, $dernier->getQuantity());
        self::assertSame(8, $dernier->getStockAfter());
        self::assertSame('Nouvel arrivage', $dernier->getComment());
        self::assertSame('admin@admin.com', $dernier->getAuthor()?->getEmail());
    }

    public function testUnAjustementQuiRendraitLeStockNegatifEstRefuse(): void
    {
        $produit = ProductFactory::createOne(['name' => 'Violon', 'stock' => 2]);
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlAjustement($produit));
        $this->client->submit($crawler->filter('form[name="stock_adjustment_form"]')->form([
            'stock_adjustment_form[delta]' => '-3',
            'stock_adjustment_form[reason]' => StockAdjustmentReason::Damage->value,
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#main', 'rendrait le stock négatif');
        self::assertSame(2, $this->stockEnBase($produit->getId()));
        self::assertCount(1, $this->mouvementsDe($produit), 'Seul le mouvement initial doit exister.');
    }

    public function testLeMotifAutreSansCommentaireEstRefuse(): void
    {
        $produit = ProductFactory::createOne(['stock' => 2]);
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlAjustement($produit));
        $this->client->submit($crawler->filter('form[name="stock_adjustment_form"]')->form([
            'stock_adjustment_form[delta]' => '1',
            'stock_adjustment_form[reason]' => StockAdjustmentReason::Other->value,
            'stock_adjustment_form[comment]' => '  ',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#main', 'Précisez le motif');
        self::assertSame(2, $this->stockEnBase($produit->getId()));
    }

    public function testUneVariationNulleEstRefusee(): void
    {
        $produit = ProductFactory::createOne(['stock' => 2]);
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlAjustement($produit));
        $this->client->submit($crawler->filter('form[name="stock_adjustment_form"]')->form([
            'stock_adjustment_form[delta]' => '0',
            'stock_adjustment_form[reason]' => StockAdjustmentReason::Inventory->value,
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSame(2, $this->stockEnBase($produit->getId()));
    }

    public function testUnJetonCsrfInvalideEstRefuse(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlAjustement($produit));
        $formulaire = $crawler->filter('form[name="stock_adjustment_form"]')->form([
            'stock_adjustment_form[delta]' => '3',
            'stock_adjustment_form[reason]' => StockAdjustmentReason::Reception->value,
            'stock_adjustment_form[_token]' => 'jeton-invalide',
        ]);
        $this->client->submit($formulaire);

        self::assertResponseStatusCodeSame(422, 'Un jeton CSRF invalide doit invalider le formulaire.');
        self::assertSame(5, $this->stockEnBase($produit->getId()), 'Le stock ne doit pas changer.');
        self::assertCount(1, $this->mouvementsDe($produit));
    }

    public function testUnClientOrdinaireRecoitUn403SurLAjustement(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', $this->urlAjustement($produit));
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', $this->urlAjustement($produit), ['stock_adjustment_form' => ['delta' => '3', 'reason' => 'reception']]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(5, $this->stockEnBase($produit->getId()));
    }

    public function testUnAnonymeEstRedirigeVersLaConnexionSurLAjustement(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);

        $this->client->request('GET', $this->urlAjustement($produit));

        self::assertResponseRedirects('/connexion');
    }

    public function testLeJournalDesMouvementsEstAccessibleAuxAdminsEtListeLesMouvements(): void
    {
        ProductFactory::createOne(['name' => 'Violon journal', 'stock' => 4]);
        $this->connecterAdmin();

        $this->client->request('GET', '/admin/stock-movement');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#main', 'Violon journal');
    }

    public function testLeJournalDesMouvementsEstInterditAuxClients(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/admin/stock-movement');

        self::assertResponseStatusCodeSame(403);
    }

    public function testLeJournalNeProposeNiCreationNiEditionNiSuppression(): void
    {
        $produit = ProductFactory::createOne(['stock' => 4]);
        $mouvement = $this->mouvementsDe($produit)[0];
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', '/admin/stock-movement');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('a[href*="/stock-movement/new"], a[href*="/edit"], .action-delete, .action-new'), 'Aucune action d\'écriture ne doit être affichée.');

        $this->client->request('GET', '/admin/stock-movement/new');
        self::assertGreaterThanOrEqual(400, $this->client->getResponse()->getStatusCode(), 'La création doit être refusée.');

        $this->client->request('GET', '/admin/stock-movement/'.$mouvement->getId().'/edit');
        self::assertGreaterThanOrEqual(400, $this->client->getResponse()->getStatusCode(), 'L\'édition doit être refusée.');

        $this->client->request('POST', '/admin/stock-movement/'.$mouvement->getId().'/delete');
        self::assertGreaterThanOrEqual(400, $this->client->getResponse()->getStatusCode(), 'La suppression doit être refusée.');
        self::assertNotNull($this->em()->find(StockMovement::class, $mouvement->getId()), 'Le mouvement doit toujours exister.');
    }

    public function testLeDetailDUnMouvementAfficheLesInformations(): void
    {
        $produit = ProductFactory::createOne(['name' => 'Violon détail', 'stock' => 4]);
        $mouvement = $this->mouvementsDe($produit)[0];
        $this->connecterAdmin();

        $this->client->request('GET', '/admin/stock-movement/'.$mouvement->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#main', 'Violon détail');
        self::assertSelectorTextContains('#main', 'Stock initial');
    }

    public function testLeDetailDUnProduitAfficheSonHistoriqueDeMouvements(): void
    {
        $produit = ProductFactory::createOne(['name' => 'Violon historique', 'stock' => 4]);
        $this->connecterAdmin();

        $this->client->request('GET', '/admin/product/'.$produit->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#main', 'Derniers mouvements de stock');
        self::assertSelectorTextContains('#main', 'Stock initial');
        self::assertSelectorExists('a[href*="ajuster-stock"]', 'L\'action « Ajuster le stock » doit être proposée.');
    }

    public function testLeFiltreStockFaibleNeGardeQueLesProduitsSousLeurSeuil(): void
    {
        ProductFactory::createOne(['name' => 'Alerte basse', 'stock' => 1, 'lowStockThreshold' => 3]);
        ProductFactory::createOne(['name' => 'Alerte pile', 'stock' => 3, 'lowStockThreshold' => 3]);
        ProductFactory::createOne(['name' => 'Stock confortable', 'stock' => 10, 'lowStockThreshold' => 3]);
        ProductFactory::createOne(['name' => 'Sans seuil rupture', 'stock' => 0]);
        $this->connecterAdmin();

        $this->client->request('GET', '/admin/product', ['filters' => ['lowStockThreshold' => ['value' => '1']], 'pageSize' => 50]);

        self::assertResponseIsSuccessful();
        $contenu = $this->client->getResponse()->getContent();
        self::assertStringContainsString('Alerte basse', $contenu);
        self::assertStringContainsString('Alerte pile', $contenu);
        self::assertStringNotContainsString('Stock confortable', $contenu);
        self::assertStringNotContainsString('Sans seuil rupture', $contenu, 'Sans seuil : aucune alerte, même en rupture.');
    }

    public function testLeTableauDeBordListeLesProduitsEnStockFaibleAvecLeurSeuil(): void
    {
        ProductFactory::createOne(['name' => 'Archet presque épuisé', 'stock' => 2, 'lowStockThreshold' => 5]);
        ProductFactory::createOne(['name' => 'Violon sans seuil', 'stock' => 1]);
        ProductFactory::createOne(['name' => 'Corde abondante', 'stock' => 50, 'lowStockThreshold' => 5]);
        $this->connecterAdmin();

        $this->client->request('GET', '/admin');
        if ($this->client->getResponse()->isRedirect()) {
            $this->client->followRedirect();
        }

        self::assertResponseIsSuccessful();
        $contenu = $this->client->getResponse()->getContent();
        self::assertStringContainsString('Archet presque épuisé', $contenu);
        self::assertStringContainsString('seuil 5', $contenu);
        self::assertStringNotContainsString('Violon sans seuil', $contenu);
        self::assertStringNotContainsString('Corde abondante', $contenu);
    }
}
