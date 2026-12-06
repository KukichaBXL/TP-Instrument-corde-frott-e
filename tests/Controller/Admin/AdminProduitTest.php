<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\OrderItem;
use App\Entity\Product;
use App\Enum\InstrumentCategory;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\AdminTestTrait;
use App\Tests\Support\PaiementTestTrait;
use Doctrine\ORM\Mapping\ClassMetadata;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AdminProduitTest extends WebTestCase
{
    use AdminTestTrait;
    use Factories;
    use PaiementTestTrait;
    use ResetDatabase;

    private KernelBrowser $client;
    private string $dossierImages;
    private string $dossierTemporaire;

    /** @var list<string> fichiers présents avant le test */
    private array $fichiersAvant = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->dossierImages = self::getContainer()->getParameter('kernel.project_dir').'/public/uploads/products';
        (new Filesystem())->mkdir($this->dossierImages);
        $this->fichiersAvant = $this->listerImages();
        $this->dossierTemporaire = sys_get_temp_dir().'/test-admin-produit-'.bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->dossierTemporaire);
    }

    protected function tearDown(): void
    {
        // Nettoie les fichiers créés par le test (uploads et images temporaires).
        $filesystem = new Filesystem();
        foreach (array_diff($this->listerImages(), $this->fichiersAvant) as $fichier) {
            $filesystem->remove($this->dossierImages.'/'.$fichier);
        }
        $filesystem->remove($this->dossierTemporaire);

        parent::tearDown();
    }

    /**
     * @return list<string>
     */
    private function listerImages(): array
    {
        return array_values(array_diff(scandir($this->dossierImages) ?: [], ['.', '..']));
    }

    /** Copie une image de démo valide sous un nom unique et renvoie son chemin. */
    private function imageAUploader(string $nom): string
    {
        $source = self::getContainer()->getParameter('kernel.project_dir').'/fixtures/images/violon.jpg';
        $cible = $this->dossierTemporaire.'/'.$nom;
        (new Filesystem())->copy($source, $cible);

        return $cible;
    }

    private function produitEnBase(string $id): ?Product
    {
        $gestionnaire = self::getContainer()->get('doctrine')->getManager();
        $gestionnaire->clear();

        return $gestionnaire->find(Product::class, $id);
    }

    /** Renseigne le champ fichier de l'image (typage explicite du champ pour l'analyse statique). */
    private static function joindreImage(Form $formulaire, string $chemin): void
    {
        $champ = $formulaire['Product[imageFile][file]'];
        self::assertInstanceOf(FileFormField::class, $champ);
        $champ->upload($chemin);
    }

    public function testCreationAvecImageStockeLePrixEnCentimesEntiers(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $crawler = $this->client->request('GET', '/admin/product/new');
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $formulaire['Product[name]'] = 'Violon créé par test';
        $formulaire['Product[description]'] = 'Description de test';
        $formulaire['Product[category]'] = (string) array_search(InstrumentCategory::Violin, InstrumentCategory::cases(), true);
        $formulaire['Product[priceInCents]'] = '199.99';
        $formulaire['Product[stock]'] = '7';
        self::joindreImage($formulaire, $this->imageAUploader('nouveau.jpg'));
        $this->client->submit($formulaire);

        self::assertResponseRedirects();
        $produit = self::getContainer()->get('doctrine')->getRepository(Product::class)->findOneBy(['name' => 'Violon créé par test']);
        self::assertNotNull($produit, 'Le produit doit être créé.');
        self::assertSame(19999, $produit->getPriceInCents(), '199,99 € doit être stocké en 19999 centimes (entier).');
        self::assertSame(7, $produit->getStock());
        self::assertNotNull($produit->getImageFilename(), 'Le nom du fichier doit être stocké.');
        self::assertFileExists($this->dossierImages.'/'.$produit->getImageFilename(), 'Le fichier doit être sur le disque.');
    }

    public function testCreationEnregistreLaFicheTechniqueEtLaMiseEnAvant(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $crawler = $this->client->request('GET', '/admin/product/new');
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $formulaire['Product[name]'] = 'Violon documenté';
        $formulaire['Product[description]'] = 'Description de test';
        $formulaire['Product[category]'] = (string) array_search(InstrumentCategory::Violin, InstrumentCategory::cases(), true);
        $formulaire['Product[priceInCents]'] = '1280.00';
        $formulaire['Product[stock]'] = '2';
        $formulaire['Product[maker]'] = 'Atelier Fictif';
        $formulaire['Product[size]'] = '4/4';
        $formulaire['Product[yearMade]'] = '2019';
        $formulaire['Product[origin]'] = 'Lyon, France';
        $formulaire['Product[woods]'] = 'Épicéa et érable';
        $formulaire['Product[provenance]'] = 'Collection privée';
        $certificat = $formulaire['Product[hasCertificate]'];
        self::assertInstanceOf(ChoiceFormField::class, $certificat);
        $certificat->tick();
        $formulaire['Product[includedServices]'] = "Essai de 14 jours\nAssurance du transport";
        $miseEnAvant = $formulaire['Product[featured]'];
        self::assertInstanceOf(ChoiceFormField::class, $miseEnAvant);
        $miseEnAvant->tick();
        self::joindreImage($formulaire, $this->imageAUploader('documente.jpg'));
        $this->client->submit($formulaire);

        self::assertResponseRedirects();
        $produit = self::getContainer()->get('doctrine')->getRepository(Product::class)->findOneBy(['name' => 'Violon documenté']);
        self::assertNotNull($produit);
        self::assertSame(128000, $produit->getPriceInCents());
        self::assertSame('Atelier Fictif', $produit->getMaker());
        self::assertSame('4/4', $produit->getSize());
        self::assertSame(2019, $produit->getYearMade());
        self::assertSame('Lyon, France', $produit->getOrigin());
        self::assertSame('Épicéa et érable', $produit->getWoods());
        self::assertSame('Collection privée', $produit->getProvenance());
        self::assertTrue($produit->hasCertificate());
        self::assertTrue($produit->isFeatured());
        self::assertSame(['Essai de 14 jours', 'Assurance du transport'], $produit->getIncludedServicesList());
    }

    public function testLaCreationSansLesNouveauxChampsLesLaisseVides(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $crawler = $this->client->request('GET', '/admin/product/new');
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $formulaire['Product[name]'] = 'Produit simple';
        $formulaire['Product[category]'] = (string) array_search(InstrumentCategory::Bow, InstrumentCategory::cases(), true);
        $formulaire['Product[priceInCents]'] = '10.00';
        $formulaire['Product[stock]'] = '1';
        self::joindreImage($formulaire, $this->imageAUploader('simple.jpg'));
        $this->client->submit($formulaire);

        self::assertResponseRedirects();
        $produit = self::getContainer()->get('doctrine')->getRepository(Product::class)->findOneBy(['name' => 'Produit simple']);
        self::assertNotNull($produit);
        self::assertNull($produit->getMaker());
        self::assertNull($produit->getYearMade());
        self::assertFalse($produit->hasCertificate());
        self::assertFalse($produit->isFeatured());
        self::assertFalse($produit->hasTechnicalSheet());
    }

    public function testUneAnneeHorsBornesEstRefusee(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $crawler = $this->client->request('GET', '/admin/product/new');
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $formulaire['Product[name]'] = 'Année impossible';
        $formulaire['Product[category]'] = (string) array_search(InstrumentCategory::Violin, InstrumentCategory::cases(), true);
        $formulaire['Product[priceInCents]'] = '10.00';
        $formulaire['Product[stock]'] = '1';
        $formulaire['Product[yearMade]'] = '1200';
        self::joindreImage($formulaire, $this->imageAUploader('annee.jpg'));
        $this->client->submit($formulaire);

        self::assertResponseStatusCodeSame(422);
        self::assertNull(self::getContainer()->get('doctrine')->getRepository(Product::class)->findOneBy(['name' => 'Année impossible']));
    }

    public function testLeFormulaireEtLIndexAffichentLesLibellesFrancais(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());
        ProductFactory::createOne(['name' => 'Pièce listée', 'maker' => 'Atelier Fictif', 'imageFilename' => 'violon.jpg']);

        $crawler = $this->client->request('GET', '/admin/product/new');
        $corps = $crawler->filter('form[name="Product"]')->text();
        foreach (['Fiche technique', 'Luthier / atelier', 'Taille / format', 'Année', 'Bois et matériaux', 'Provenance / historique', 'Services inclus', 'Mise en avant', 'Sélection d\'exception'] as $libelle) {
            self::assertStringContainsString($libelle, $corps, 'Libellé français absent du formulaire : '.$libelle);
        }

        $crawler = $this->client->request('GET', '/admin/product');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Atelier Fictif', $crawler->filter('table')->text(), 'La colonne luthier doit figurer à l\'index.');
        self::assertStringContainsString('Nom', $crawler->filter('thead')->text());
    }

    public function testLeRemplacementDUneImageConserveLAncienFichierSurLeDisque(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());
        $produit = ProductFactory::createOne(['name' => 'Produit à image', 'imageFilename' => 'violon.jpg']);
        // Premier upload via le formulaire : produit avec une image propre au test.
        $crawler = $this->client->request('GET', '/admin/product/'.$produit->getId()->toRfc4122().'/edit');
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        self::joindreImage($formulaire, $this->imageAUploader('premiere.jpg'));
        $this->client->submit($formulaire);
        self::assertResponseRedirects();
        $premier = $this->produitEnBase($produit->getId()->toRfc4122())->getImageFilename();
        self::assertNotSame('violon.jpg', $premier);
        self::assertFileExists($this->dossierImages.'/'.$premier);

        // Vieillit `updatedAt` : sans cela, deux envois dans la même seconde ne changent pas la valeur,
        // Doctrine ne détecte aucune modification et Vich n'envoie pas le fichier (artefact de test).
        $metadonnees = self::getContainer()->get('doctrine')->getManager()->getClassMetadata(Product::class);
        \assert($metadonnees instanceof ClassMetadata);
        $table = $metadonnees->getTableName();
        self::getContainer()->get('doctrine')->getConnection()->executeStatement(
            \sprintf('UPDATE `%s` SET updated_at = :date', $table),
            ['date' => '2000-01-01 00:00:00'],
        );

        // Second upload : remplace l'image.
        $crawler = $this->client->request('GET', '/admin/product/'.$produit->getId()->toRfc4122().'/edit');
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        self::joindreImage($formulaire, $this->imageAUploader('seconde.jpg'));
        $this->client->submit($formulaire);
        self::assertResponseRedirects();

        $second = $this->produitEnBase($produit->getId()->toRfc4122())->getImageFilename();
        self::assertNotSame($premier, $second, 'Le nom du fichier doit changer.');
        self::assertFileExists($this->dossierImages.'/'.$premier, 'L\'ancien fichier doit rester sur le disque (snapshot).');
        self::assertFileExists($this->dossierImages.'/'.$second);
    }

    public function testLEditionNEcrasePasLeStockDecrementeEntreTemps(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());
        $produit = ProductFactory::createOne(['name' => 'Alto', 'stock' => 5, 'imageFilename' => 'violon.jpg']);
        $id = $produit->getId()->toRfc4122();

        // L'admin ouvre la fiche (stock 5)...
        $crawler = $this->client->request('GET', '/admin/product/'.$id.'/edit');
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        self::assertTrue($formulaire->get('Product[stock]')->isDisabled(), 'Le stock doit être désactivé (non soumis) en édition.');

        // ...un paiement décrémente le stock entre-temps...
        $metadonnees = self::getContainer()->get('doctrine')->getManager()->getClassMetadata(Product::class);
        \assert($metadonnees instanceof ClassMetadata);
        $table = $metadonnees->getTableName();
        self::getContainer()->get('doctrine')->getConnection()->executeStatement(
            \sprintf('UPDATE `%s` SET stock = 3', $table),
        );

        // ...puis l'admin enregistre une autre modification.
        $formulaire['Product[name]'] = 'Alto corrigé';
        $this->client->submit($formulaire);
        self::assertResponseRedirects();

        $enBase = $this->produitEnBase($id);
        self::assertSame('Alto corrigé', $enBase->getName());
        self::assertSame(3, $enBase->getStock(), 'Le stock décrémenté par le paiement doit être conservé.');
    }

    public function testLaSuppressionDUnProduitMetLaLigneAuNullEtConserveSnapshotEtFichier(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());
        $produit = ProductFactory::createOne(['name' => 'Violon vendu', 'priceInCents' => 29900, 'stock' => 5, 'imageFilename' => 'violon.jpg']);
        $this->creerCommande(UserFactory::createOne(), [[$produit, 2]], OrderStatus::Paid);
        $id = $produit->getId()->toRfc4122();
        $this->injecterJeton($this->client, 'ea-delete-App\Controller\Admin\ProductCrudController', 'jeton-de-test');

        $this->client->request('POST', '/admin/product/'.$id.'/delete', ['token' => 'jeton-de-test']);

        self::assertResponseRedirects();
        self::assertNull($this->produitEnBase($id), 'Le produit doit être supprimé.');
        $ligne = self::getContainer()->get('doctrine')->getRepository(OrderItem::class)->findOneBy([]);
        self::assertNull($ligne->getProduct(), 'OrderItem.product doit passer à NULL.');
        self::assertSame('Violon vendu', $ligne->getProductName(), 'Le snapshot du nom doit rester.');
        self::assertSame(29900, $ligne->getUnitPriceInCents(), 'Le snapshot du prix doit rester.');
        self::assertSame('violon.jpg', $ligne->getProductImage(), 'Le snapshot de l\'image doit rester.');
        self::assertFileExists($this->dossierImages.'/violon.jpg', 'Le fichier image doit rester sur le disque.');
    }
}
