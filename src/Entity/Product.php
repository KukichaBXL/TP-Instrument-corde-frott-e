<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\InstrumentCategory;
use App\Repository\ProductRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Vich\UploaderBundle\Mapping\Attribute as Vich;

#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[ORM\Index(name: 'IDX_PRODUCT_CATEGORY', fields: ['category'])]
#[Vich\Uploadable]
class Product
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $name = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 30, enumType: InstrumentCategory::class)]
    #[Assert\NotNull]
    private ?InstrumentCategory $category = null;

    /** Prix en centimes (ex. 1999 pour 19,99 €). */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(100000000, message: 'Le prix ne peut pas dépasser 1 000 000 €.')]
    private int $priceInCents = 0;

    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(100000, message: 'Le stock ne peut pas dépasser {{ compared_value }}.')]
    private int $stock = 0;

    /** Seuil d'alerte de stock faible (inclus) ; null = aucune alerte (instruments, pièces uniques). */
    #[ORM\Column(type: Types::SMALLINT, nullable: true, options: ['unsigned' => true])]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(1000)]
    private ?int $lowStockThreshold = null;

    /** Nom du fichier seul, renseigné par Vich. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $imageFilename = null;

    #[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]
    #[Assert\Image(maxSize: '5M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'])]
    private ?File $imageFile = null;

    #[ORM\Column(length: 150, nullable: true)]
    #[Assert\Length(max: 150)]
    private ?string $maker = null;

    #[ORM\Column(name: 'instrument_size', length: 30, nullable: true)]
    #[Assert\Length(max: 30)]
    private ?string $size = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true, options: ['unsigned' => true])]
    #[Assert\Range(min: 1550, max: 2100)]
    private ?int $yearMade = null;

    #[ORM\Column(length: 150, nullable: true)]
    #[Assert\Length(max: 150)]
    private ?string $origin = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $woods = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 2000)]
    private ?string $provenance = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $hasCertificate = false;

    /** Un service par ligne. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 2000)]
    private ?string $includedServices = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $featured = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getCategory(): ?InstrumentCategory
    {
        return $this->category;
    }

    public function setCategory(InstrumentCategory $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getPriceInCents(): int
    {
        return $this->priceInCents;
    }

    public function setPriceInCents(int $priceInCents): static
    {
        $this->priceInCents = $priceInCents;

        return $this;
    }

    public function getStock(): int
    {
        return $this->stock;
    }

    /**
     * @internal réservé à la saisie initiale (formulaire de création, fixtures) ; toute variation ultérieure
     *           passe par App\Service\Stock\StockManager
     */
    public function setStock(int $stock): static
    {
        $this->stock = $stock;

        return $this;
    }

    public function getLowStockThreshold(): ?int
    {
        return $this->lowStockThreshold;
    }

    public function setLowStockThreshold(?int $lowStockThreshold): static
    {
        $this->lowStockThreshold = $lowStockThreshold;

        return $this;
    }

    /** Vrai si un seuil est défini et que le stock l'atteint ou passe en dessous. */
    public function isLowStock(): bool
    {
        return null !== $this->lowStockThreshold && $this->stock <= $this->lowStockThreshold;
    }

    /**
     * Décrémente le stock (garde-fou : la disponibilité est vérifiée sous verrou par l'appelant).
     *
     * @internal réservé à App\Service\Stock\StockManager, qui journalise le mouvement
     */
    public function decreaseStock(int $quantity): void
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité à retirer du stock doit être positive.');
        }
        if ($quantity > $this->stock) {
            throw new \DomainException('Stock insuffisant pour retirer cette quantité.');
        }

        $this->stock -= $quantity;
    }

    /**
     * Incrémente le stock.
     *
     * @internal réservé à App\Service\Stock\StockManager, qui journalise le mouvement
     */
    public function increaseStock(int $quantity): void
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité à ajouter au stock doit être positive.');
        }

        $this->stock += $quantity;
    }

    public function getMaker(): ?string
    {
        return $this->maker;
    }

    public function setMaker(?string $maker): static
    {
        $this->maker = $maker;

        return $this;
    }

    public function getSize(): ?string
    {
        return $this->size;
    }

    public function setSize(?string $size): static
    {
        $this->size = $size;

        return $this;
    }

    public function getYearMade(): ?int
    {
        return $this->yearMade;
    }

    public function setYearMade(?int $yearMade): static
    {
        $this->yearMade = $yearMade;

        return $this;
    }

    public function getOrigin(): ?string
    {
        return $this->origin;
    }

    public function setOrigin(?string $origin): static
    {
        $this->origin = $origin;

        return $this;
    }

    public function getWoods(): ?string
    {
        return $this->woods;
    }

    public function setWoods(?string $woods): static
    {
        $this->woods = $woods;

        return $this;
    }

    public function getProvenance(): ?string
    {
        return $this->provenance;
    }

    public function setProvenance(?string $provenance): static
    {
        $this->provenance = $provenance;

        return $this;
    }

    public function hasCertificate(): bool
    {
        return $this->hasCertificate;
    }

    public function setHasCertificate(bool $hasCertificate): static
    {
        $this->hasCertificate = $hasCertificate;

        return $this;
    }

    public function getIncludedServices(): ?string
    {
        return $this->includedServices;
    }

    public function setIncludedServices(?string $includedServices): static
    {
        $this->includedServices = $includedServices;

        return $this;
    }

    /**
     * Services inclus, un par ligne : lignes nettoyées, lignes vides retirées.
     *
     * @return list<string>
     */
    public function getIncludedServicesList(): array
    {
        if (null === $this->includedServices) {
            return [];
        }

        $lines = array_map('trim', preg_split('/\R/u', $this->includedServices) ?: []);

        return array_values(array_filter($lines, static fn (string $line): bool => '' !== $line));
    }

    /** Vrai si au moins un champ de la fiche technique est renseigné (ou le certificat fourni). */
    public function hasTechnicalSheet(): bool
    {
        foreach ([$this->maker, $this->size, $this->yearMade, $this->origin, $this->woods, $this->provenance] as $value) {
            if (null !== $value && '' !== $value) {
                return true;
            }
        }

        return $this->hasCertificate;
    }

    public function isFeatured(): bool
    {
        return $this->featured;
    }

    public function setFeatured(bool $featured): static
    {
        $this->featured = $featured;

        return $this;
    }

    public function getImageFilename(): ?string
    {
        return $this->imageFilename;
    }

    public function setImageFilename(?string $imageFilename): static
    {
        $this->imageFilename = $imageFilename;

        return $this;
    }

    public function getImageFile(): ?File
    {
        return $this->imageFile;
    }

    /**
     * Met à jour updatedAt quand un fichier est fourni : sans cela Doctrine ne détecte aucun
     * changement et Vich ne déclenche pas l'upload.
     */
    public function setImageFile(?File $imageFile): static
    {
        $this->imageFile = $imageFile;

        if (null !== $imageFile) {
            $this->updatedAt = new \DateTimeImmutable();
        }

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
