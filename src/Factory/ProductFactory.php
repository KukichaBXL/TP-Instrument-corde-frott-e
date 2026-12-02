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
     * Catalogue de démo : [nom, catégorie, description, prix en centimes, stock].
     *
     * @return list<array{string, InstrumentCategory, string, int, int}>
     */
    public static function catalogue(): array
    {
        return [
            ["Violon d'étude 4/4 Cremona", InstrumentCategory::Violin, "Violon d'étude en épicéa et érable flammé, monté avec cordes Dominant : idéal pour débuter.", 29900, 12],
            ['Violon Stentor Student II 3/4', InstrumentCategory::Violin, 'Violon 3/4 pour jeune musicien, vernis brun clair, étui et archet inclus.', 21900, 8],
            ["Violon d'atelier Maître Lefèvre", InstrumentCategory::Violin, "Violon d'atelier façon Stradivarius, table en épicéa de Haute-Savoie, sonorité chaude et projetée.", 189000, 3],
            ['Alto 40 cm Yamaha Série Standard', InstrumentCategory::Viola, 'Alto de 40 cm au timbre rond, fond en érable, montage soigné.', 54900, 5],
            ['Alto de concert Atelier Mirecourt', InstrumentCategory::Viola, "Alto de luthier, vernis à l'huile, grande profondeur dans les graves.", 245000, 2],
            ['Violoncelle 4/4 Eastman VC100', InstrumentCategory::Cello, "Violoncelle d'étude massif, cordes Larsen, housse rembourrée fournie.", 129000, 4],
            ['Violoncelle 3/4 Cremona SC-130', InstrumentCategory::Cello, 'Violoncelle 3/4 pour élève, chevalet réglé et pique antidérapante.', 98000, 3],
            ['Contrebasse 3/4 Gewa Pure', InstrumentCategory::DoubleBass, "Contrebasse en bois lamellé, sonorité franche pour l'orchestre comme pour le jazz.", 219000, 2],
            ['Archet violon en bois de Pernambouc', InstrumentCategory::Bow, 'Archet 4/4 en pernambouc, crin de Mongolie, baguette octogonale équilibrée.', 32500, 15],
            ['Archet violoncelle en fibre de carbone', InstrumentCategory::Bow, 'Archet 4/4 en carbone, robuste et léger, pour le travail quotidien.', 17900, 10],
            ['Archet contrebasse allemand', InstrumentCategory::Bow, 'Archet de contrebasse à talon allemand, bois de brésilet, crin blanc.', 24900, 4],
            ['Jeu de cordes Dominant pour violon', InstrumentCategory::Accessory, 'Jeu complet de 4 cordes Dominant, sonorité chaleureuse et stable.', 4590, 40],
            ['Colophane Pirastro Gold', InstrumentCategory::Accessory, 'Colophane premium pour violon et alto, adhérence régulière.', 1290, 60],
            ["Mentonnière et coussin d'épaule", InstrumentCategory::Accessory, 'Ensemble ergonomique réglable pour violon 4/4 : confort pendant les longues séances.', 3490, 25],
            ['Sourdine pratique en caoutchouc', InstrumentCategory::Accessory, "Sourdine d'étude pour répéter sans déranger les voisins.", 890, 80],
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
            'imageFilename' => $this->installerImage($categorie),
        ];
    }

    /**
     * Copie l'image de démo dans public/uploads/products/ et renvoie son nom de fichier.
     * Le nom est renseigné directement (pas d'upload Vich) : Vich ne supprime rien au rechargement.
     */
    public function installerImage(InstrumentCategory $categorie): string
    {
        $nom = self::IMAGES[$categorie->value];
        $filesystem = new Filesystem();
        $filesystem->copy(
            $this->projectDir.'/fixtures/images/'.$nom,
            $this->projectDir.'/public/uploads/products/'.$nom,
            true,
        );

        return $nom;
    }
}
