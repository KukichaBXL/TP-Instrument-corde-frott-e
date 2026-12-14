<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Carrier;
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

    // Horodatages posés par setStatus() selon le statut atteint (tous les chemins : paiement, admin, fixtures).
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $shippedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $refundedAt = null;

    #[ORM\Column(length: 30, nullable: true, enumType: Carrier::class)]
    private ?Carrier $shippingCarrier = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $trackingNumber = null;

    /** Motif interne du remboursement : jamais exposé au client. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $refundReason = null;

    /** Note interne unique : jamais exposée au client ni dans les emails. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $internalNote = null;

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

        match ($status) {
            OrderStatus::Paid => $this->paidAt = $this->updatedAt,
            OrderStatus::Shipped => $this->shippedAt = $this->updatedAt,
            OrderStatus::Cancelled => $this->cancelledAt = $this->updatedAt,
            OrderStatus::Refunded => $this->refundedAt = $this->updatedAt,
            default => null,
        };
    }

    /**
     * Enregistre l'expédition (appelé par le listener de la transition `ship`, la commande étant encore payée).
     *
     * @throws \LogicException si la commande n'est pas payée, déjà expédiée, ou si le suivi manque
     */
    public function recordShipment(Carrier $carrier, ?string $trackingNumber): void
    {
        if (OrderStatus::Paid !== $this->status) {
            throw new \LogicException('Seule une commande payée peut être expédiée.');
        }
        if (null !== $this->shippingCarrier) {
            throw new \LogicException('L\'expédition de cette commande est déjà enregistrée.');
        }

        $trackingNumber = null === $trackingNumber || '' === trim($trackingNumber) ? null : trim($trackingNumber);
        if ($carrier->requiresTrackingNumber() && null === $trackingNumber) {
            throw new \LogicException('Le numéro de suivi est obligatoire pour ce transporteur.');
        }
        if (null !== $trackingNumber && mb_strlen($trackingNumber) > 100) {
            throw new \LogicException('Le numéro de suivi est trop long.');
        }
        if (null !== $trackingNumber && 1 !== preg_match('/^[A-Za-z0-9 .\-\/]{1,100}$/', $trackingNumber)) {
            throw new \LogicException('Le numéro de suivi contient des caractères non autorisés.');
        }

        $this->shippingCarrier = $carrier;
        $this->trackingNumber = $trackingNumber;
    }

    /**
     * Enregistre le motif (interne) du remboursement ; appelé par le listener de la transition `refund`.
     *
     * @throws \LogicException si la commande n'est pas remboursable, si un motif existe déjà ou s'il est trop long
     */
    public function recordRefundReason(?string $reason): void
    {
        if (!\in_array($this->status, [OrderStatus::Paid, OrderStatus::Shipped], true)) {
            throw new \LogicException('Seule une commande payée ou expédiée peut être remboursée.');
        }
        if (null !== $this->refundReason) {
            throw new \LogicException('Le motif de remboursement est déjà enregistré.');
        }

        $reason = null === $reason || '' === trim($reason) ? null : trim($reason);
        if (null !== $reason && mb_strlen($reason) > 255) {
            throw new \LogicException('Le motif de remboursement est trop long.');
        }
        if (null !== $reason && 1 === preg_match('/[\r\n]/', $reason)) {
            throw new \LogicException('Le motif de remboursement ne doit pas contenir de retour à la ligne.');
        }

        $this->refundReason = $reason;
    }

    public function setInternalNote(?string $note): void
    {
        $note = null === $note || '' === trim($note) ? null : trim($note);
        if (null !== $note && mb_strlen($note) > 5000) {
            throw new \InvalidArgumentException('La note interne ne peut pas dépasser 5000 caractères.');
        }

        $this->internalNote = $note;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function getShippedAt(): ?\DateTimeImmutable
    {
        return $this->shippedAt;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function getRefundedAt(): ?\DateTimeImmutable
    {
        return $this->refundedAt;
    }

    public function getShippingCarrier(): ?Carrier
    {
        return $this->shippingCarrier;
    }

    public function getTrackingNumber(): ?string
    {
        return $this->trackingNumber;
    }

    public function getRefundReason(): ?string
    {
        return $this->refundReason;
    }

    public function getInternalNote(): ?string
    {
        return $this->internalNote;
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
