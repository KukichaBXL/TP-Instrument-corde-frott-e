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
     * Catalogue de démo fictif (luthiers, ateliers et pièces inventés) : 15 pièces, chacune avec sa photo
     * de fixtures/images/. Les positions 0 à 14 sont référencées par AppStory.
     *
     * @return list<array{name: string, category: InstrumentCategory, description: string, priceInCents: int, stock: int, image: string, maker?: string, size?: string, yearMade?: int, origin?: string, woods?: string, provenance?: string, hasCertificate?: bool, includedServices?: string, featured?: bool}>
     */
    public static function catalogue(): array
    {
        $servicesInstrument = "Réglage personnalisé par l'atelier\nÉtui inclus\nAssurance du transport\nEssai de 14 jours\nPremier entretien offert";
        $servicesArchet = "Réglage personnalisé par l'atelier\nÉtui inclus\nAssurance du transport\nEssai de 14 jours";
        $boisInstrument = "Table en épicéa (Alpes, Jura), fond et éclisses en érable ondé, touche en ébène, vernis à l'huile";
        $boisArchet = 'Baguette en pernambouc, hausse en ébène, garnitures en argent';

        return [
            [
                'name' => 'Violon « Aurore », Atelier Marest-Valclair',
                'category' => InstrumentCategory::Violin,
                'description' => "Violon de concert d'une grande clarté, construit sur un modèle classique de l'école de Crémone. Son timbre lumineux et sa réponse immédiate conviennent aussi bien à l'orchestre qu'à la musique de chambre.",
                'priceInCents' => 1280000,
                'stock' => 2,
                'image' => 'met-503010-violon.jpg',
                'maker' => 'Atelier Marest-Valclair',
                'size' => '4/4',
                'yearMade' => 2019,
                'origin' => 'Lyon, France',
                'woods' => $boisInstrument,
                'hasCertificate' => true,
                'includedServices' => $servicesInstrument,
            ],
            [
                'name' => 'Violon 3/4 « Prélude », Atelier Marest-Valclair',
                'category' => InstrumentCategory::Violin,
                'description' => "Un violon 3/4 pensé pour accompagner les années de formation. Fond en érable finement flammé, vernis souple et son rond : un instrument d'étude qui n'a rien d'un instrument de compromis.",
                'priceInCents' => 480000,
                'stock' => 3,
                'image' => 'met-504514-violon.jpg',
                'maker' => 'Atelier Marest-Valclair',
                'size' => '3/4',
                'yearMade' => 2022,
                'origin' => 'Lyon, France',
                'woods' => $boisInstrument,
                'includedServices' => $servicesInstrument,
            ],
            [
                'name' => "Violon d'Ottavio Belcastri, Crémone 1926",
                'category' => InstrumentCategory::Violin,
                'description' => "Violon d'un luthier crémonais de l'entre-deux-guerres, d'une patine remarquable et d'une sonorité chaude, profonde, qui s'est ouverte avec les décennies. Une pièce d'exception, accompagnée de son historique.",
                'priceInCents' => 3850000,
                'stock' => 1,
                'image' => 'met-503045-violon.jpg',
                'maker' => 'Ottavio Belcastri',
                'size' => '4/4',
                'yearMade' => 1926,
                'origin' => 'Crémone, Italie',
                'woods' => $boisInstrument,
                'provenance' => "Collection privée lyonnaise, puis succession d'un violoniste d'orchestre. Fond et éclisses restaurés par l'atelier de la maison en 2018.",
                'hasCertificate' => true,
                'includedServices' => $servicesInstrument,
                'featured' => true,
            ],
            [
                'name' => 'Alto « Sérénade » 40,5 cm, Atelier Corvelle',
                'category' => InstrumentCategory::Viola,
                'description' => "Alto de 40,5 cm au caractère chaleureux, dont la table brun-rouge répond avec souplesse à l'archet. Ses graves veloutés et son médium généreux en font un compagnon de choix pour le quatuor.",
                'priceInCents' => 1590000,
                'stock' => 2,
                'image' => 'met-505718-alto.jpg',
                'maker' => 'Atelier Corvelle',
                'size' => '40,5 cm',
                'yearMade' => 2017,
                'origin' => 'Mirecourt, France',
                'woods' => $boisInstrument,
                'hasCertificate' => true,
                'includedServices' => $servicesInstrument,
            ],
            [
                'name' => "Alto d'Ilse Morgenthal, 1964",
                'category' => InstrumentCategory::Viola,
                'description' => "Alto de 41 cm sorti de l'atelier d'une luthière de Markneukirchen, au vernis brun-rouge délicatement patiné. Sa voix sombre et noble reste très homogène sur toute l'étendue de la tessiture.",
                'priceInCents' => 2980000,
                'stock' => 1,
                'image' => 'met-503931-alto.jpg',
                'maker' => 'Ilse Morgenthal',
                'size' => '41 cm',
                'yearMade' => 1964,
                'origin' => 'Markneukirchen, Allemagne',
                'woods' => $boisInstrument,
                'provenance' => "Acquis auprès de la famille d'un altiste de l'orchestre de chambre de Leipzig ; vérifié et réglé par l'atelier de la maison.",
                'hasCertificate' => true,
                'includedServices' => $servicesInstrument,
                'featured' => true,
            ],
            [
                'name' => 'Violoncelle « Nocturne », Atelier Marest-Valclair',
                'category' => InstrumentCategory::Cello,
                'description' => "Violoncelle de concert d'une ampleur sonore rare, au vernis rouge profond. Les graves sont puissants sans lourdeur et les aigus restent chantants, même dans les grandes salles.",
                'priceInCents' => 2450000,
                'stock' => 2,
                'image' => 'met-505461-violoncelle.jpg',
                'maker' => 'Atelier Marest-Valclair',
                'size' => '4/4',
                'yearMade' => 2015,
                'origin' => 'Lyon, France',
                'woods' => $boisInstrument,
                'hasCertificate' => true,
                'includedServices' => $servicesInstrument,
                'featured' => true,
            ],
            [
                'name' => 'Violoncelle 7/8 de Gaspard Delorme-Rives, 1958',
                'category' => InstrumentCategory::Cello,
                'description' => "Violoncelle 7/8 d'un luthier parisien de l'après-guerre, très apprécié des interprètes de petite et moyenne taille. Sa patine d'usage témoigne d'une longue vie de concerts, et son timbre n'a rien perdu de sa rondeur.",
                'priceInCents' => 3200000,
                'stock' => 1,
                'image' => 'met-503234-violoncelle.jpg',
                'maker' => 'Gaspard Delorme-Rives',
                'size' => '7/8',
                'yearMade' => 1958,
                'origin' => 'Paris, France',
                'woods' => $boisInstrument,
                'provenance' => "Ancienne pièce d'un conservatoire de province, puis collection privée. Révision complète par l'atelier de la maison.",
                'hasCertificate' => true,
                'includedServices' => $servicesInstrument,
            ],
            [
                'name' => 'Contrebasse 3/4 « Grave », Atelier Brévannes',
                'category' => InstrumentCategory::DoubleBass,
                'description' => "Contrebasse 3/4 à fond plat, robuste et d'une grande franchise d'attaque. Elle trouve sa place aussi bien dans le pupitre d'un orchestre que dans une formation de jazz.",
                'priceInCents' => 2150000,
                'stock' => 1,
                'image' => 'met-503176-contrebasse.jpg',
                'maker' => 'Atelier Brévannes',
                'size' => '3/4',
                'yearMade' => 1972,
                'origin' => 'Mirecourt, France',
                'woods' => "Table en épicéa, fond et éclisses en érable, touche en ébène, vernis à l'huile",
                'provenance' => "Instrument d'orchestre régional, entièrement révisé par l'atelier de la maison.",
                'hasCertificate' => true,
                'includedServices' => $servicesInstrument,
            ],
            [
                'name' => "Archet de violon d'Émile Saint-Aubrac, vers 1934",
                'category' => InstrumentCategory::Bow,
                'description' => "Archet de violon d'un maître archetier parisien, à la baguette finement octogonale et à l'équilibre remarquable. Il offre un legato soyeux et un spiccato précis.",
                'priceInCents' => 1180000,
                'stock' => 1,
                'image' => 'archet-1.jpg',
                'maker' => 'Émile Saint-Aubrac',
                'size' => '4/4',
                'yearMade' => 1934,
                'origin' => 'Paris, France',
                'woods' => $boisArchet,
                'provenance' => 'Collection privée parisienne ; rehairage récent par l\'atelier de la maison.',
                'hasCertificate' => true,
                'includedServices' => $servicesArchet,
                'featured' => true,
            ],
            [
                'name' => 'Archet de violoncelle, Atelier Saint-Aubrac',
                'category' => InstrumentCategory::Bow,
                'description' => "Archet de violoncelle fidèle à la tradition parisienne, taillé dans un pernambouc de belle densité. Sa baguette vive et stable se prête aussi bien au grand cantabile qu'aux traits virtuoses.",
                'priceInCents' => 640000,
                'stock' => 3,
                'image' => 'archet-2.jpg',
                'maker' => 'Atelier Saint-Aubrac',
                'size' => '4/4',
                'yearMade' => 2021,
                'origin' => 'Paris, France',
                'woods' => $boisArchet,
                'hasCertificate' => true,
                'includedServices' => $servicesArchet,
            ],
            [
                'name' => 'Archet de contrebasse à hausse allemande, Atelier Brévannes',
                'category' => InstrumentCategory::Bow,
                'description' => "Archet de contrebasse à hausse allemande, large et franc, pour une prise de corde ferme. Un outil de travail sobre et fiable, apprécié des musiciens d'orchestre.",
                'priceInCents' => 390000,
                'stock' => 2,
                'image' => 'archet-3.jpg',
                'maker' => 'Atelier Brévannes',
                'size' => '3/4',
                'yearMade' => 2020,
                'origin' => 'Mirecourt, France',
                'woods' => 'Baguette en pernambouc, hausse en ébène, garnitures en maillechort',
                'includedServices' => $servicesArchet,
            ],
            [
                'name' => 'Étui de violon en cuir pleine fleur, Sellerie Valmontier',
                'category' => InstrumentCategory::Accessory,
                'description' => "Étui de violon 4/4 gainé de cuir pleine fleur, avec intérieur en velours et deux porte-archets. Coque légère et rigide, il protège l'instrument des chocs comme des variations d'humidité.",
                'priceInCents' => 145000,
                'stock' => 5,
                'image' => 'accessoire-etui.jpg',
                'maker' => 'Sellerie Valmontier',
                'size' => '4/4',
                'yearMade' => 2024,
                'origin' => 'France',
                'woods' => 'Coque en peuplier, gainage cuir pleine fleur, intérieur velours',
            ],
            [
                'name' => "Colophane d'atelier, coffret de trois pains",
                'category' => InstrumentCategory::Accessory,
                'description' => "Trois pains de colophane clarifiée, élaborée selon la recette de l'atelier. Une accroche régulière et peu poudreuse, pour un son net du premier au dernier jour.",
                'priceInCents' => 9500,
                'stock' => 30,
                'image' => 'accessoire-colophane.jpg',
                'maker' => 'Atelier de la maison',
                'origin' => 'France',
            ],
            [
                'name' => "Jeu de cordes en boyau filé argent pour violon, Filature d'Orvanne",
                'category' => InstrumentCategory::Accessory,
                'description' => 'Jeu complet de quatre cordes en boyau filé argent, au timbre chaud et complexe. Elles stabilisent rapidement et subliment les instruments de caractère.',
                'priceInCents' => 18500,
                'stock' => 20,
                'image' => 'accessoire-cordes.jpg',
                'maker' => "Filature d'Orvanne",
                'size' => '4/4',
                'origin' => 'France',
            ],
            [
                'name' => 'Sourdine en ébène et argent, Atelier Corvelle',
                'category' => InstrumentCategory::Accessory,
                'description' => "Sourdine de violon taillée dans l'ébène, rehaussée d'un filet d'argent. Elle voile le son sans l'étouffer, pour des pianissimi pleins de couleur.",
                'priceInCents' => 6900,
                'stock' => 12,
                'image' => 'accessoire-sourdine.jpg',
                'maker' => 'Atelier Corvelle',
                'origin' => 'Mirecourt, France',
                'woods' => 'Ébène, filet en argent',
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
