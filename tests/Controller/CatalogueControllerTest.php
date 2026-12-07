<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Enum\InstrumentCategory;
use App\Factory\ProductFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CatalogueControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** Crée des produits d'une catégorie, dans l'ordre de création (noms « Nom 01 », « Nom 02 »…). */
    private function creerProduits(int $nombre, InstrumentCategory $categorie, string $prefixe): void
    {
        for ($i = 1; $i <= $nombre; ++$i) {
            ProductFactory::createOne([
                'name' => \sprintf('%s %02d', $prefixe, $i),
                'category' => $categorie,
                'priceInCents' => 1000 + $i,
                'stock' => 5,
                'imageFilename' => 'violon.jpg',
            ]);
        }
    }

    public function testLeCatalogueListeTousLesProduits(): void
    {
        $this->creerProduits(3, InstrumentCategory::Violin, 'Violon');

        $this->client->request('GET', '/catalogue');

        self::assertResponseIsSuccessful();
        $noms = $this->client->getCrawler()->filter('.card__title')->each(static fn ($n): string => trim($n->text()));
        self::assertEqualsCanonicalizing(['Violon 01', 'Violon 02', 'Violon 03'], $noms, 'Les 3 produits doivent être listés une fois chacun.');
    }

    public function testLAccueilNAffichePasLeCatalogueMaisLieVersLui(): void
    {
        $this->creerProduits(3, InstrumentCategory::Violin, 'Violon');
        ProductFactory::createOne(['name' => 'Pièce de la sélection', 'featured' => true, 'stock' => 1, 'imageFilename' => 'violon.jpg']);

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        $noms = $crawler->filter('.card__title')->each(static fn ($n): string => trim($n->text()));
        self::assertSame(['Pièce de la sélection'], $noms, 'L\'accueil ne doit afficher que la sélection d\'exception.');
        self::assertGreaterThan(0, $crawler->filter('a[href="/catalogue"]')->count(), 'L\'accueil doit lier vers /catalogue.');
    }

    public function testLeCatalogueAfficheLesBadgesVenduEtPieceUnique(): void
    {
        ProductFactory::createOne(['name' => 'Alto épuisé', 'category' => InstrumentCategory::Viola, 'stock' => 0, 'imageFilename' => 'alto.jpg']);
        ProductFactory::createOne(['name' => 'Violon rare', 'category' => InstrumentCategory::Violin, 'stock' => 1, 'imageFilename' => 'violon.jpg']);

        $crawler = $this->client->request('GET', '/catalogue');

        self::assertResponseIsSuccessful();
        $badges = $crawler->filter('.card')->each(static fn ($carte): array => [
            trim($carte->filter('.card__title')->text()),
            $carte->filter('.badge')->each(static fn ($b): string => trim($b->text())),
        ]);
        $parNom = array_column($badges, 1, 0);
        self::assertContains('Vendu', $parNom['Alto épuisé'], 'Un produit épuisé doit porter le badge « Vendu ».');
        self::assertContains('Pièce unique', $parNom['Violon rare'], 'Un produit en un exemplaire doit porter le badge « Pièce unique ».');
        self::assertGreaterThan(0, $crawler->filter('.card svg')->count(), 'Les icônes SVG doivent être rendues côté serveur.');
    }

    public function testUnCatalogueVideAfficheUnMessage(): void
    {
        $this->client->request('GET', '/catalogue');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Aucun produit');
    }

    public function testLaPaginationCoupeA9ProduitsParPage(): void
    {
        $this->creerProduits(12, InstrumentCategory::Violin, 'Violon');

        $crawler = $this->client->request('GET', '/catalogue');
        self::assertCount(9, $crawler->filter('.card'), 'La première page doit contenir 9 produits.');
        self::assertSelectorTextContains('.pagination', 'Page 1 sur 2');
        // Plus récent d'abord
        self::assertSame('Violon 12', trim($crawler->filter('.card__title')->first()->text()), 'Le produit le plus récent doit venir en premier.');

        $crawler = $this->client->request('GET', '/catalogue?page=2');
        self::assertResponseIsSuccessful();
        self::assertCount(3, $crawler->filter('.card'), 'La seconde page doit contenir les 3 produits restants.');
        self::assertSelectorTextContains('.pagination', 'Page 2 sur 2');
        self::assertSame('Violon 01', trim($crawler->filter('.card__title')->last()->text()));
    }

    #[DataProvider('pagesInvalides')]
    public function testUnNumeroDePageInvalideDonne404(string $page): void
    {
        $this->client->request('GET', '/catalogue?page='.$page);

        self::assertResponseStatusCodeSame(404, \sprintf('?page=%s doit être refusé en 404.', $page));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesInvalides(): iterable
    {
        yield 'zéro' => ['0'];
        yield 'négative' => ['-1'];
        yield 'texte' => ['abc'];
    }

    public function testUneCategorieInconnueDonne404(): void
    {
        $this->client->request('GET', '/catalogue?category=trompette');

        self::assertResponseStatusCodeSame(404);
    }

    public function testLeFiltreParCategorieNeMontreQueSesProduits(): void
    {
        $this->creerProduits(2, InstrumentCategory::Cello, 'Violoncelle');
        $this->creerProduits(3, InstrumentCategory::Bow, 'Archet');

        $crawler = $this->client->request('GET', '/catalogue?category=cello');

        self::assertResponseIsSuccessful();
        $noms = $crawler->filter('.card__title')->each(static fn ($n): string => trim($n->text()));
        self::assertCount(2, $noms, 'Seuls les 2 violoncelles doivent apparaître.');
        foreach ($noms as $nom) {
            self::assertStringStartsWith('Violoncelle', $nom);
        }
    }

    public function testLaPaginationConserveLaCategorie(): void
    {
        $this->creerProduits(10, InstrumentCategory::Cello, 'Violoncelle');
        $this->creerProduits(1, InstrumentCategory::Bow, 'Archet');

        $crawler = $this->client->request('GET', '/catalogue?category=cello');

        self::assertCount(9, $crawler->filter('.card'));
        self::assertStringContainsString('category=cello', (string) $crawler->filter('.pagination a')->attr('href'), 'Le lien « Suivant » doit conserver le filtre.');
    }

    public function testLaFicheProduitAfficheLesInformations(): void
    {
        $produit = ProductFactory::createOne([
            'name' => 'Violon de test',
            'description' => 'Une description unique.',
            'category' => InstrumentCategory::Violin,
            'priceInCents' => 29900,
            'stock' => 3,
            'imageFilename' => 'violon.jpg',
        ]);

        $this->client->request('GET', '/produit/'.$produit->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Violon de test');
        self::assertSelectorTextContains('.product__price', '299');
        self::assertSelectorTextContains('.stock--ok', '3 en stock');
        self::assertSelectorTextContains('.product__description', 'Une description unique.');
    }

    public function testLaFicheIndiqueLaRupture(): void
    {
        $produit = ProductFactory::createOne(['stock' => 0, 'imageFilename' => 'violon.jpg']);

        $this->client->request('GET', '/produit/'.$produit->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.stock--out');
    }

    public function testUnUuidInconnuDonne404(): void
    {
        $this->client->request('GET', '/produit/'.Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnIdentifiantQuiNEstPasUnUuidDonne404(): void
    {
        $this->client->request('GET', '/produit/12');

        self::assertResponseStatusCodeSame(404);
    }

    public function testLaFicheAfficheLaFicheTechniqueEtLeCertificat(): void
    {
        $produit = ProductFactory::createOne([
            'name' => 'Violon documenté',
            'maker' => 'Atelier Fictif',
            'yearMade' => 1926,
            'origin' => 'Crémone, Italie',
            'size' => '4/4',
            'woods' => 'Épicéa et érable',
            'hasCertificate' => true,
            'includedServices' => "Essai de 14 jours\n\n  Assurance du transport  \n",
            'stock' => 1,
            'imageFilename' => 'violon.jpg',
        ]);

        $crawler = $this->client->request('GET', '/produit/'.$produit->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $fiche = $crawler->filter('.product-specs')->text();
        foreach (['Atelier Fictif', '1926', 'Crémone, Italie', '4/4', 'Épicéa et érable', 'Certificat'] as $attendu) {
            self::assertStringContainsString($attendu, $fiche, 'La fiche technique doit contenir « '.$attendu.' ».');
        }
        self::assertSelectorExists('.badge-certificate');
        $services = $crawler->filter('.product-services li')->each(static fn ($n): string => trim($n->text()));
        self::assertSame(['Essai de 14 jours', 'Assurance du transport'], $services, 'Un service par ligne non vide.');
    }

    public function testLaFicheSansDonneesTechniquesNAffichePasLaFicheNiLeCertificat(): void
    {
        $produit = ProductFactory::createOne(['stock' => 1, 'imageFilename' => 'violon.jpg']);

        $this->client->request('GET', '/produit/'.$produit->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.product-specs');
        self::assertSelectorNotExists('.badge-certificate');
        self::assertSelectorNotExists('.product-services');
    }

    public function testLaCarteAfficheLeLuthierSeulementSiRenseigne(): void
    {
        ProductFactory::createOne(['name' => 'Avec luthier', 'maker' => 'Atelier Fictif', 'imageFilename' => 'violon.jpg']);
        ProductFactory::createOne(['name' => 'Sans luthier', 'maker' => null, 'imageFilename' => 'violon.jpg']);

        $crawler = $this->client->request('GET', '/catalogue');

        self::assertResponseIsSuccessful();
        $makers = $crawler->filter('.card__maker')->each(static fn ($n): string => trim($n->text()));
        self::assertSame(['Atelier Fictif'], $makers);
    }
}
