<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\StockAdjustmentReason;
use App\Enum\StockMovementType;
use App\Repository\StockMovementRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Journal immuable des variations de stock : jamais modifié ni supprimé par l'application
 * (constructeurs nommés, aucun setter). `Product.stock` reste la valeur de référence.
 */
#[ORM\Entity(repositoryClass: StockMovementRepository::class)]
#[ORM\Index(name: 'IDX_STOCK_MOVEMENT_PRODUCT_DATE', fields: ['product', 'createdAt'])]
class StockMovement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Product $product;

    /** Snapshot : l'historique survit à la suppression du produit. */
    #[ORM\Column(length: 255)]
    private string $productName;

    #[ORM\Column(length: 20, enumType: StockMovementType::class)]
    private StockMovementType $type;

    /** Variation signée (négative pour une vente), jamais nulle. */
    #[ORM\Column(type: Types::INTEGER)]
    private int $quantity;

    /** Stock résultant après le mouvement. */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    private int $stockAfter;

    #[ORM\Column(length: 30, nullable: true, enumType: StockAdjustmentReason::class)]
    private ?StockAdjustmentReason $reason;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $comment;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'order_id', nullable: true, onDelete: 'SET NULL')]
    private ?Order $relatedOrder;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $author;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    private function __construct(
        Product $product,
        StockMovementType $type,
        int $quantity,
        int $stockAfter,
        ?StockAdjustmentReason $reason = null,
        ?string $comment = null,
        ?Order $relatedOrder = null,
        ?User $author = null,
    ) {
        if (0 === $quantity) {
            throw new \InvalidArgumentException('Un mouvement de stock ne peut pas être nul.');
        }
        if ($stockAfter < 0) {
            throw new \InvalidArgumentException('Le stock résultant ne peut pas être négatif.');
        }

        $this->product = $product;
        $this->productName = $product->getName();
        $this->type = $type;
        $this->quantity = $quantity;
        $this->stockAfter = $stockAfter;
        $this->reason = $reason;
        $this->comment = $comment;
        $this->relatedOrder = $relatedOrder;
        $this->author = $author;
        $this->createdAt = new \DateTimeImmutable();
    }

    /** Stock saisi à la création du produit (ou repris de l'existant). */
    public static function initial(Product $product, int $stock, ?User $author = null, ?string $comment = null): self
    {
        return new self($product, StockMovementType::Initial, $stock, $stock, comment: $comment, author: $author);
    }

    public static function sale(Product $product, int $quantity, int $stockAfter, Order $order): self
    {
        return new self($product, StockMovementType::Sale, -abs($quantity), $stockAfter, relatedOrder: $order);
    }

    public static function refundRestock(Product $product, int $quantity, int $stockAfter, Order $order): self
    {
        return new self($product, StockMovementType::RefundRestock, abs($quantity), $stockAfter, relatedOrder: $order);
    }

    public static function adjustment(Product $product, int $delta, int $stockAfter, StockAdjustmentReason $reason, ?string $comment, User $author): self
    {
        return new self($product, StockMovementType::Adjustment, $delta, $stockAfter, $reason, $comment, null, $author);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function getProductName(): string
    {
        return $this->productName;
    }

    public function getType(): StockMovementType
    {
        return $this->type;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getStockAfter(): int
    {
        return $this->stockAfter;
    }

    public function getReason(): ?StockAdjustmentReason
    {
        return $this->reason;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function getRelatedOrder(): ?Order
    {
        return $this->relatedOrder;
    }

    public function getAuthor(): ?User
    {
        return $this->author;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
