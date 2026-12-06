<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Product;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class ProductTest extends TestCase
{
    private function produit(int $stock): Product
    {
        return (new Product())->setStock($stock);
    }

    public function testDecreaseStockRetireLaQuantite(): void
    {
        $produit = $this->produit(5);

        $produit->decreaseStock(2);

        self::assertSame(3, $produit->getStock(), 'Le stock doit diminuer de la quantité retirée.');
    }

    public function testDecreaseStockPeutViderLeStock(): void
    {
        $produit = $this->produit(5);

        $produit->decreaseStock(5);

        self::assertSame(0, $produit->getStock(), 'Retirer tout le stock est autorisé.');
    }

    public function testDecreaseStockRefuseUneQuantiteNulle(): void
    {
        $produit = $this->produit(5);

        try {
            $produit->decreaseStock(0);
            self::fail('Une quantité nulle doit lever une InvalidArgumentException.');
        } catch (\InvalidArgumentException) {
            self::assertSame(5, $produit->getStock(), 'Le stock ne doit pas changer.');
        }
    }

    public function testDecreaseStockRefuseUneQuantiteNegative(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->produit(5)->decreaseStock(-1);
    }

    public function testDecreaseStockRefuseUneQuantiteSuperieureAuStock(): void
    {
        $produit = $this->produit(2);

        try {
            $produit->decreaseStock(3);
            self::fail('Une quantité supérieure au stock doit lever une DomainException.');
        } catch (\DomainException) {
            self::assertSame(2, $produit->getStock(), 'Le stock ne doit pas changer après un refus.');
        }
    }

    public function testLesNouveauxChampsSontVidesParDefaut(): void
    {
        $produit = new Product();

        self::assertNull($produit->getMaker());
        self::assertNull($produit->getSize());
        self::assertNull($produit->getYearMade());
        self::assertNull($produit->getOrigin());
        self::assertNull($produit->getWoods());
        self::assertNull($produit->getProvenance());
        self::assertNull($produit->getIncludedServices());
        self::assertFalse($produit->hasCertificate(), 'Le certificat est faux par défaut.');
        self::assertFalse($produit->isFeatured(), 'La mise en avant est fausse par défaut.');
    }

    public function testLesSettersDeLaFicheTechniqueSontFluidesEtStockentLesValeurs(): void
    {
        $produit = (new Product())
            ->setMaker('Atelier Fictif')
            ->setSize('4/4')
            ->setYearMade(1926)
            ->setOrigin('Crémone, Italie')
            ->setWoods('Épicéa')
            ->setProvenance('Collection privée')
            ->setHasCertificate(true)
            ->setIncludedServices('Essai')
            ->setFeatured(true);

        self::assertSame('Atelier Fictif', $produit->getMaker());
        self::assertSame('4/4', $produit->getSize());
        self::assertSame(1926, $produit->getYearMade());
        self::assertSame('Crémone, Italie', $produit->getOrigin());
        self::assertSame('Épicéa', $produit->getWoods());
        self::assertSame('Collection privée', $produit->getProvenance());
        self::assertTrue($produit->hasCertificate());
        self::assertTrue($produit->isFeatured());
    }

    public function testLaListeDesServicesIgnoreLignesVidesEspacesEtRetoursWindows(): void
    {
        $produit = (new Product())->setIncludedServices("  Essai de 14 jours \r\n\r\n\t\nAssurance du transport\n   \nÉtui inclus");

        self::assertSame(
            ['Essai de 14 jours', 'Assurance du transport', 'Étui inclus'],
            $produit->getIncludedServicesList(),
            'Chaque ligne non vide doit devenir un service nettoyé.',
        );
    }

    public function testLaListeDesServicesEstVideSansTexteOuAvecDesLignesBlanches(): void
    {
        self::assertSame([], (new Product())->getIncludedServicesList());
        self::assertSame([], (new Product())->setIncludedServices(" \n \r\n")->getIncludedServicesList());
    }

    public function testUnProduitSansDonneeNAPasDeFicheTechnique(): void
    {
        self::assertFalse((new Product())->hasTechnicalSheet());
        self::assertFalse((new Product())->setMaker('')->hasTechnicalSheet(), 'Une chaîne vide ne compte pas.');
    }

    /**
     * @return iterable<string, array{Product}>
     */
    public static function produitsAvecFicheTechnique(): iterable
    {
        yield 'luthier' => [(new Product())->setMaker('Atelier')];
        yield 'taille' => [(new Product())->setSize('4/4')];
        yield 'année' => [(new Product())->setYearMade(2020)];
        yield 'origine' => [(new Product())->setOrigin('Lyon')];
        yield 'bois' => [(new Product())->setWoods('Érable')];
        yield 'provenance' => [(new Product())->setProvenance('Collection privée')];
        yield 'certificat seul' => [(new Product())->setHasCertificate(true)];
    }

    #[DataProvider('produitsAvecFicheTechnique')]
    public function testUnSeulChampRenseigneSuffitPourAvoirUneFicheTechnique(Product $produit): void
    {
        self::assertTrue($produit->hasTechnicalSheet());
    }

    /**
     * @return iterable<string, array{int|null, int}>
     */
    public static function anneesAValider(): iterable
    {
        yield 'absente' => [null, 0];
        yield 'borne basse' => [1550, 0];
        yield 'borne haute' => [2100, 0];
        yield 'trop ancienne' => [1549, 1];
        yield 'trop lointaine' => [2101, 1];
    }

    #[DataProvider('anneesAValider')]
    public function testLAnneeDeFabricationEstBorneeEntre1550Et2100(?int $annee, int $violationsAttendues): void
    {
        $validateur = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        $violations = $validateur->validateProperty((new Product())->setYearMade($annee), 'yearMade');

        self::assertCount($violationsAttendues, $violations, 'Année '.var_export($annee, true));
    }
}
