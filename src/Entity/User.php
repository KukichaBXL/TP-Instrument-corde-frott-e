<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'user')]
#[ORM\UniqueConstraint(name: 'UNIQ_IDENTIFIER_EMAIL', fields: ['email'])]
#[UniqueEntity(fields: ['email'], message: 'validator.user.email_unique')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    /** Téléphone facultatif : chiffres, espaces et signes usuels, 6 à 30 caractères. */
    public const string PHONE_PATTERN = '/^\+?[0-9 .()-]{6,30}$/';

    public const string DEFAULT_LOCALE = 'fr';

    /** Langues proposées par la vitrine. */
    public const array LOCALES = ['fr', 'en'];

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private string $email = '';

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = [];

    /** Hash du mot de passe uniquement, jamais le mot de passe en clair. */
    #[ORM\Column(length: 255)]
    private string $password = '';

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $firstName = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $lastName = null;

    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Regex(pattern: self::PHONE_PATTERN, message: 'validator.phone_invalid')]
    private ?string $phone = null;

    /** Nouvelle adresse e-mail en attente de confirmation (changement d'e-mail par lien signé). */
    #[ORM\Column(length: 180, nullable: true)]
    private ?string $pendingEmail = null;

    /** Adresse e-mail confirmée par lien signé (inscription) ; requise pour commander. */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $isVerified = false;

    /** Langue du client (`fr` ou `en`) : sert aux emails qui lui sont adressés. */
    #[ORM\Column(length: 2, options: ['default' => 'fr'])]
    private string $locale = self::DEFAULT_LOCALE;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = mb_strtolower(trim($email));

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';

        return array_values(array_unique($roles));
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    /**
     * Méthode encore exigée par UserInterface en 7.4 (dépréciée) : aucune donnée sensible à effacer.
     */
    public function eraseCredentials(): void
    {
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): static
    {
        $this->firstName = self::clean($firstName);

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(?string $lastName): static
    {
        $this->lastName = self::clean($lastName);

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

    public function getPendingEmail(): ?string
    {
        return $this->pendingEmail;
    }

    public function setPendingEmail(?string $pendingEmail): static
    {
        $this->pendingEmail = null === $pendingEmail ? null : mb_strtolower(trim($pendingEmail));

        return $this;
    }

    /**
     * Prénom et nom, ou `null` si les deux sont vides.
     */
    public function getFullName(): ?string
    {
        $nom = trim(($this->firstName ?? '').' '.($this->lastName ?? ''));

        return '' === $nom ? null : $nom;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    /** Une langue inconnue est ramenée à la langue par défaut (liste blanche). */
    public function setLocale(string $locale): static
    {
        $this->locale = \in_array($locale, self::LOCALES, true) ? $locale : self::DEFAULT_LOCALE;

        return $this;
    }

    public function isVerified(): bool
    {
        return $this->isVerified;
    }

    public function setVerified(bool $isVerified): static
    {
        $this->isVerified = $isVerified;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** Texte rogné ; chaîne vide ramenée à null. */
    private static function clean(?string $value): ?string
    {
        $value = null === $value ? '' : trim($value);

        return '' === $value ? null : $value;
    }
}
