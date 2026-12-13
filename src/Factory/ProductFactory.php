<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Product;
use App\Enum\InstrumentCategory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Product>
 */
final class ProductFactory extends PersistentObjectFactory
{
    /** Image de démo (fixtures/images/) associée à chaque catégorie. */
    private const array IMAGES = [
        'violin' => 'violon.jpg',
        'viola' => 'alto.jpg',
        'cello' => 'violoncelle.jpg',
        'double_bass' => 'contrebasse.jpg',
        'bow' => 'archet.jpg',
        'accessory' => 'accessoire.jpg',
    ];

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    public static function class(): string
    {
        return Product::class;
    }

    /**
     * Catalogue de démo : 15 pièces, chacune avec sa photo de fixtures/images/. Les instruments et archets
     * (positions 0 à 10) sont attribués à de vrais luthiers et photographiés au Metropolitan Museum of Art
     * (domaine public, CC0) : ce sont des pièces de musée, présentées à titre d'illustration, aucune n'est
     * réellement vendue. La maison qui les propose, elle, reste fictive. Les positions 0 à 14 sont référencées
     * par AppStory.
     *
     * @return list<array{name: string, category: InstrumentCategory, description: string, priceInCents: int, stock: int, lowStockThreshold?: int, image: string, maker?: string, size?: string, yearMade?: int, origin?: string, woods?: string, provenance?: string, hasCertificate?: bool, includedServices?: string, featured?: bool}>
     */
    public static function catalogue(): array
    {
        $servicesInstrument = "Réglage personnalisé par l'atelier\nÉtui inclus\nAssurance du transport\nEssai de 14 jours\nPremier entretien offert";
        $servicesArchet = "Réglage personnalisé par l'atelier\nÉtui inclus\nAssurance du transport\nEssai de 14 jours";
        $boisInstrument = 'Épicéa, érable et ébène (composition habituelle de la famille, non détaillée par le musée)';
        $boisArchet = 'Baguette en pernambouc, hausse en ébène, garnitures en argent';

        return [
            [
                'name' => 'Violon de August Gemünder & Sons, New York 1893',
                'category' => InstrumentCategory::Violin,
                'description' => "Violon construit à New York par August Martin Ludwig Gemünder (1814-1895), luthier né en Allemagne dont la firme prend le nom d'August Gemünder & Sons à partir de 1890. L'instrument est décrit par le musée comme un violon en épicéa, érable et ébène.",
                'priceInCents' => 1450000,
                'stock' => 1,
                'image' => 'met-504401-violon.jpg',
                'maker' => 'August Gemünder & Sons',
                'size' => '4/4',
                'yearMade' => 1893,
                'origin' => 'New York, États-Unis',
                'woods' => 'Épicéa, érable, ébène',
                'includedServices' => $servicesInstrument,
            ],
            [
                'name' => 'Violon de François-Louis Pique, Paris 1803',
                'category' => InstrumentCategory::Violin,
                'description' => 'Violon de François-Louis Pique (1757-1822), luthier formé à Mirecourt puis établi à Paris, contemporain de Lupot. Le musée le décrit comme un violon en épicéa et érable.',
                'priceInCents' => 6800000,
                'stock' => 1,
                'image' => 'met-504515-violon.jpg',
                'maker' => 'François-Louis Pique',
                'yearMade' => 1803,
                'origin' => 'Paris, France',
                'woods' => 'Épicéa, érable',
                'hasCertificate' => true,
                'includedServices' => $servicesInstrument,
            ],
            [
                'name' => 'Violon de Carlo Antonio Testore, Milan 1737',
                'category' => InstrumentCategory::Violin,
                'description' => "Violon de Carlo Antonio Testore (vers 1693-1765), fils de Carlo Giuseppe Testore et représentant de l'école milanaise de lutherie. Un instrument de 1737, signé d'une famille de luthiers majeure du XVIIIe siècle.",
                'priceInCents' => 11500000,
                'stock' => 1,
                'image' => 'met-504514-violon.jpg',
                'maker' => 'Carlo Antonio Testore',
                'yearMade' => 1737,
                'origin' => 'Milan, Italie',
                'woods' => $boisInstrument,
                'hasCertificate' => true,
                'includedServices' => $servicesInstrument,
                'featured' => true,
            ],
            [
                'name' => 'Alto de August Gemünder & Sons, New York 1893',
                'category' => InstrumentCategory::Viola,
                'description' => "Alto de 40,1 cm de caisse, construit à New York par la firme August Gemünder & Sons, fondée par un luthier originaire d'Allemagne. Il date de la même année que le violon et le violoncelle de la maison Gemünder du catalogue.",
                'priceInCents' => 1650000,
                'stock' => 1,
                'image' => 'met-504403-alto.jpg',
                'maker' => 'August Gemünder & Sons',
                'size' => '40,1 cm',
                'yearMade' => 1893,
                'origin' => 'New York, États-Unis',
                'woods' => $boisInstrument,
                'includedServices' => $servicesInstrument,
            ],
            [
                'name' => 'Alto de Benjamin Banks, Salisbury 1791',
                'category' => InstrumentCategory::Viola,
                'description' => "Alto de Benjamin Banks (1727-1795), figure majeure de la lutherie anglaise, installé à Salisbury. Une pièce de la fin du XVIIIe siècle, signée d'un maître reconnu.",
                'priceInCents' => 2400000,
                'stock' => 1,
                'image' => 'met-503931-alto.jpg',
                'maker' => 'Benjamin Banks',
                'yearMade' => 1791,
                'origin' => 'Salisbury, Royaume-Uni',
                'woods' => $boisInstrument,
                'hasCertificate' => true,
                'includedServices' => $servicesInstrument,
                'featured' => true,
            ],
            [
                'name' => 'Violoncelle de August Gemünder & Sons, New York 1893',
                'category' => InstrumentCategory::Cello,
                'description' => "Violoncelle de 4/4 (caisse d'environ 75 cm) construit à New York en 1893 par la firme August Gemünder & Sons. Un instrument américain de la fin du XIXe siècle, issu d'un atelier fondé par un luthier allemand émigré.",
                'priceInCents' => 3200000,
                'stock' => 1,
                'image' => 'met-504404-violoncelle.jpg',
                'maker' => 'August Gemünder & Sons',
                'size' => '4/4',
                'yearMade' => 1893,
                'origin' => 'New York, États-Unis',
                'woods' => $boisInstrument,
                'includedServices' => $servicesInstrument,
            ],
            [
                'name' => 'Violoncelle attribué à François-Louis Pique, Paris vers 1800',
                'category' => InstrumentCategory::Cello,
                'description' => "Violoncelle attribué à François-Louis Pique (1757-1822), luthier formé à Mirecourt puis établi à Paris. L'attribution est celle du musée : l'instrument n'est pas signé de façon certaine.",
                'priceInCents' => 7500000,
                'stock' => 1,
                'image' => 'met-503234-violoncelle.jpg',
                'maker' => 'François-Louis Pique (attribué à)',
                'yearMade' => 1800,
                'origin' => 'Paris, France',
                'woods' => $boisInstrument,
                'hasCertificate' => true,
                'includedServices' => $servicesInstrument,
                'featured' => true,
            ],
            [
                'name' => 'Contrebasse de Charles Plumerel, Paris, XVIIIe siècle',
                'category' => InstrumentCategory::DoubleBass,
                'description' => "Contrebasse de Charles Plumerel, luthier parisien du XVIIIe siècle, datée par le musée de la seconde moitié du siècle. La photographie d'archive la montre avec son archet.",
                'priceInCents' => 4500000,
                'stock' => 1,
                'image' => 'met-501551-contrebasse.jpg',
                'maker' => 'Charles Plumerel',
                'origin' => 'Paris, France',
                'woods' => 'Bois et laiton, selon le musée',
                'hasCertificate' => true,
                'includedServices' => $servicesInstrument,
            ],
            [
                'name' => 'Archet de violon de François Nicolas Voirin, Paris vers 1870',
                'category' => InstrumentCategory::Bow,
                'description' => 'Archet de François Nicolas Voirin (1833-1885), formé à Mirecourt puis longtemps collaborateur de Jean-Baptiste Vuillaume à Paris. Le musée le date des années 1860-1880.',
                'priceInCents' => 2600000,
                'stock' => 1,
                'image' => 'met-504517-archet.jpg',
                'maker' => 'François Nicolas Voirin',
                'size' => '4/4',
                'yearMade' => 1870,
                'origin' => 'Paris, France',
                'woods' => $boisArchet,
                'hasCertificate' => true,
                'includedServices' => $servicesArchet,
                'featured' => true,
            ],
            [
                'name' => 'Archet de violon d\'Alfred Joseph Lamy, Paris vers 1910',
                'category' => InstrumentCategory::Bow,
                'description' => "Archet d'Alfred Joseph Lamy (1850-1919), élève de Voirin et archetier à Paris. Le musée le date des années 1900-1920.",
                'priceInCents' => 850000,
                'stock' => 1,
                'image' => 'met-504518-archet.jpg',
                'maker' => 'Alfred Joseph Lamy',
                'size' => '4/4',
                'yearMade' => 1910,
                'origin' => 'Paris, France',
                'woods' => $boisArchet,
                'includedServices' => $servicesArchet,
            ],
            [
                'name' => 'Archet de violoncelle de James Dodd, Londres, début du XIXe siècle',
                'category' => InstrumentCategory::Bow,
                'description' => "Archet de violoncelle de James Dodd, de la famille d'archetiers londoniens du même nom. Le musée le date du début du XIXe siècle.",
                'priceInCents' => 450000,
                'stock' => 1,
                'image' => 'met-503154-archet.jpg',
                'maker' => 'James Dodd',
                'origin' => 'Londres, Royaume-Uni',
                'woods' => 'Baguette en bois et garnitures diverses, selon le musée',
                'includedServices' => $servicesArchet,
            ],
            [
                'name' => 'Étui de violon BAM Hightech Contoured',
                'category' => InstrumentCategory::Accessory,
                'description' => "Étui de violon 4/4 de la gamme Hightech de BAM, de forme contoured. Une coque rigide et légère pour transporter l'instrument.",
                'priceInCents' => 48000,
                'stock' => 5,
                'lowStockThreshold' => 3,
                'image' => 'accessoire-etui.jpg',
                'maker' => 'BAM',
                'size' => '4/4',
                'origin' => 'France',
            ],
            [
                'name' => 'Colophane Bernardel pour violon, alto et violoncelle',
                'category' => InstrumentCategory::Accessory,
                'description' => "Colophane de la maison Bernardel, utilisable sur les violons, altos et violoncelles. Un accessoire courant pour préparer les crins de l'archet.",
                'priceInCents' => 1400,
                'stock' => 30,
                'lowStockThreshold' => 3,
                'image' => 'accessoire-colophane.jpg',
                'maker' => 'Bernardel',
                'origin' => 'France',
            ],
            [
                'name' => 'Jeu de cordes Pirastro Oliv pour violon (boyau)',
                'category' => InstrumentCategory::Accessory,
                'description' => 'Jeu de cordes Pirastro de la gamme Oliv pour violon, à âme en boyau. Une référence appréciée des violonistes qui jouent sur cordes en boyau.',
                'priceInCents' => 14000,
                'stock' => 20,
                'lowStockThreshold' => 3,
                'image' => 'accessoire-cordes.jpg',
                'maker' => 'Pirastro',
                'size' => '4/4',
                'origin' => 'Allemagne',
            ],
            [
                'name' => 'Lot de sourdines : sourdine d\'hôtel en métal et sourdine Tourte en caoutchouc',
                'category' => InstrumentCategory::Accessory,
                'description' => "Deux sourdines de violon : une sourdine d'hôtel en métal, pour étudier sans gêner le voisinage, et une sourdine Tourte en caoutchouc, pour atténuer le son en concert.",
                'priceInCents' => 2900,
                'stock' => 12,
                'lowStockThreshold' => 3,
                'image' => 'accessoire-sourdine.jpg',
            ],
        ];
    }

    protected function defaults(): array
    {
        $categorie = self::faker()->randomElement(InstrumentCategory::cases());

        return [
            'name' => 'Instrument '.self::faker()->unique()->numerify('####'),
            'description' => self::faker()->sentence(14),
            'category' => $categorie,
            // Montant en centimes entier, jamais de flottant.
            'priceInCents' => self::faker()->numberBetween(500, 150000),
            'stock' => self::faker()->numberBetween(0, 30),
            'lowStockThreshold' => null,
            'imageFilename' => $this->installerImageDeCategorie($categorie),
        ];
    }

    /**
     * Copie une photo de fixtures/images/ dans public/uploads/products/ et renvoie son nom de fichier.
     * Le nom est renseigné directement (pas d'upload Vich) : Vich ne supprime rien au rechargement.
     * Repli sur l'image générique de la catégorie si le fichier n'existe pas.
     */
    public function installerImage(string $fichier, ?InstrumentCategory $repli = null): string
    {
        $filesystem = new Filesystem();
        if (!$filesystem->exists($this->projectDir.'/fixtures/images/'.$fichier)) {
            if (null === $repli) {
                throw new \InvalidArgumentException(\sprintf('Image de démo introuvable : %s', $fichier));
            }
            $fichier = self::IMAGES[$repli->value];
        }

        $filesystem->copy(
            $this->projectDir.'/fixtures/images/'.$fichier,
            $this->projectDir.'/public/uploads/products/'.$fichier,
            true,
        );

        return $fichier;
    }

    /** Copie l'image générique de la catégorie (violon.jpg, alto.jpg…) et renvoie son nom. */
    public function installerImageDeCategorie(InstrumentCategory $categorie): string
    {
        return $this->installerImage(self::IMAGES[$categorie->value]);
    }
}
