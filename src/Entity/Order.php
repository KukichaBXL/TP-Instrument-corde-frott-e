<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use App\ValueObject\PostalAddress;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: '`order`')] // « order » est un mot réservé SQL : nom cité
#[ORM\Index(name: 'IDX_ORDER_STATUS', fields: ['status'])]
class Order
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $customer;

    #[ORM\Column(length: 20, enumType: OrderStatus::class)]
    private OrderStatus $status = OrderStatus::Cart;

    /** Total en centimes, recalculé par addItem() ; aucun setter. */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    private int $totalInCents = 0;

    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(targetEntity: OrderItem::class, mappedBy: 'order', cascade: ['persist'], orphanRemoval: true)]
    private Collection $items;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    // Instantané de l'adresse de livraison (ni embeddable ni clé étrangère : archive immuable).
    // Nullable : commandes antérieures à l'ADR 0007. Aucun setter.
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $shippingFirstName = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $shippingLastName = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $shippingCompany = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $shippingLine1 = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $shippingLine2 = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $shippingPostalCode = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $shippingCity = null;

    #[ORM\Column(length: 2, nullable: true, options: ['fixed' => true])]
    private ?string $shippingCountryCode = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $shippingPhone = null;

    public function __construct(User $customer, PostalAddress $shippingAddress)
    {
        $this->id = Uuid::v7();
        $this->customer = $customer;
        $this->shippingFirstName = $shippingAddress->firstName;
        $this->shippingLastName = $shippingAddress->lastName;
        $this->shippingCompany = $shippingAddress->company;
        $this->shippingLine1 = $shippingAddress->line1;
        $this->shippingLine2 = $shippingAddress->line2;
        $this->shippingPostalCode = $shippingAddress->postalCode;
        $this->shippingCity = $shippingAddress->city;
        $this->shippingCountryCode = $shippingAddress->countryCode;
        $this->shippingPhone = $shippingAddress->phone;
        $this->items = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCustomer(): User
    {
        return $this->customer;
    }

    /**
     * Adresse de livraison figée à la commande ; `null` pour les commandes antérieures à son introduction.
     */
    public function getShippingAddress(): ?PostalAddress
    {
        if (null === $this->shippingFirstName || null === $this->shippingLastName || null === $this->shippingLine1
            || null === $this->shippingPostalCode || null === $this->shippingCity || null === $this->shippingCountryCode) {
            return null;
        }

        return new PostalAddress(
            $this->shippingFirstName,
            $this->shippingLastName,
            $this->shippingCompany,
            $this->shippingLine1,
            $this->shippingLine2,
            $this->shippingPostalCode,
            $this->shippingCity,
            $this->shippingCountryCode,
            $this->shippingPhone,
        );
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    public function isPendingPayment(): bool
    {
        return OrderStatus::PendingPayment === $this->status;
    }

    /**
     * @internal réservée au marking store du workflow `order_process` : ne jamais l'appeler
     *           directement, passer par `WorkflowInterface::apply()`
     *
     * @param array<string, mixed> $context
     */
    public function setStatus(OrderStatus $status, array $context = []): void
    {
        $this->status = $status;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getTotalInCents(): int
    {
        return $this->totalInCents;
    }

    /**
     * @return Collection<int, OrderItem>
     */
    public function getItems(): Collection
    {
        return $this->items;
    }

    /**
     * Ajoute une ligne (snapshot du produit) et recalcule le total.
     */
    public function addItem(Product $product, int $quantity): static
    {
        $this->items->add(OrderItem::fromProduct($this, $product, $quantity));
        $this->recalculateTotal();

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

    private function recalculateTotal(): void
    {
        $this->totalInCents = array_sum(
            $this->items->map(static fn (OrderItem $item): int => $item->getLineTotalInCents())->toArray(),
        );
    }
}
