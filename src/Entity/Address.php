<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AddressRepository;
use App\ValueObject\PostalAddress;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Adresse du carnet d'un client. Les commandes n'ont aucun lien vers elle : elles en copient un instantané.
 */
#[ORM\Entity(repositoryClass: AddressRepository::class)]
#[ORM\Table(name: 'address')]
class Address
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $owner;

    #[ORM\Column(length: 50, nullable: true)]
    #[Assert\Length(max: 50, maxMessage: 'Le libellé ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $label = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Veuillez indiquer le prénom.')]
    #[Assert\Length(max: 100, maxMessage: 'Le prénom ne doit pas dépasser {{ limit }} caractères.')]
    private string $firstName = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Veuillez indiquer le nom.')]
    #[Assert\Length(max: 100, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.')]
    private string $lastName = '';

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100, maxMessage: 'La société ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $company = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: "Veuillez indiquer l'adresse.")]
    #[Assert\Length(max: 255, maxMessage: "L'adresse ne doit pas dépasser {{ limit }} caractères.")]
    private string $line1 = '';

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255, maxMessage: 'Le complément ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $line2 = null;

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank(message: 'Veuillez indiquer le code postal.')]
    #[Assert\Length(max: 20, maxMessage: 'Le code postal ne doit pas dépasser {{ limit }} caractères.')]
    private string $postalCode = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Veuillez indiquer la ville.')]
    #[Assert\Length(max: 100, maxMessage: 'La ville ne doit pas dépasser {{ limit }} caractères.')]
    private string $city = '';

    #[ORM\Column(length: 2, options: ['fixed' => true])]
    #[Assert\NotBlank(message: 'Veuillez choisir un pays.')]
    #[Assert\Country(message: "Ce pays n'est pas valide.")]
    private string $countryCode = '';

    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Regex(pattern: User::PHONE_PATTERN, message: "Ce numéro de téléphone n'est pas valide.")]
    private ?string $phone = null;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $isDefault = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $owner)
    {
        $this->id = Uuid::v7();
        $this->owner = $owner;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(?string $label): static
    {
        $this->label = self::clean($label);

        return $this;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): static
    {
        $this->firstName = self::clean($firstName) ?? '';

        return $this;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function setLastName(?string $lastName): static
    {
        $this->lastName = self::clean($lastName) ?? '';

        return $this;
    }

    public function getCompany(): ?string
    {
        return $this->company;
    }

    public function setCompany(?string $company): static
    {
        $this->company = self::clean($company);

        return $this;
    }

    public function getLine1(): string
    {
        return $this->line1;
    }

    public function setLine1(?string $line1): static
    {
        $this->line1 = self::clean($line1) ?? '';

        return $this;
    }

    public function getLine2(): ?string
    {
        return $this->line2;
    }

    public function setLine2(?string $line2): static
    {
        $this->line2 = self::clean($line2);

        return $this;
    }

    public function getPostalCode(): string
    {
        return $this->postalCode;
    }

    public function setPostalCode(?string $postalCode): static
    {
        $this->postalCode = self::clean($postalCode) ?? '';

        return $this;
    }

    public function getCity(): string
    {
        return $this->city;
    }

    public function setCity(?string $city): static
    {
        $this->city = self::clean($city) ?? '';

        return $this;
    }

    public function getCountryCode(): string
    {
        return $this->countryCode;
    }

    public function setCountryCode(?string $countryCode): static
    {
        $this->countryCode = strtoupper(self::clean($countryCode) ?? '');

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): static
    {
        $this->phone = self::clean($phone);

        return $this;
    }

    public function isDefault(): bool
    {
        return $this->isDefault;
    }

    /**
     * @internal réservée à `App\Service\AddressBook`, qui garantit l'unicité de l'adresse par défaut
     */
    public function markAsDefault(bool $isDefault): void
    {
        $this->isDefault = $isDefault;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Copie immuable pour le snapshot de commande.
     */
    public function toPostalAddress(): PostalAddress
    {
        return new PostalAddress(
            $this->firstName,
            $this->lastName,
            $this->company,
            $this->line1,
            $this->line2,
            $this->postalCode,
            $this->city,
            $this->countryCode,
            $this->phone,
        );
    }

    /** Texte rogné ; chaîne vide ramenée à null. */
    private static function clean(?string $value): ?string
    {
        $value = null === $value ? '' : trim($value);

        return '' === $value ? null : $value;
    }
}
