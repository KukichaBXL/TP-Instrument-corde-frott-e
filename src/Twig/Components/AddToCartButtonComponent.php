<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Product;
use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
final class AddToCartButtonComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public Product $product;

    #[LiveProp(writable: true)]
    public int $quantity = 1;

    public ?string $feedback = null;

    public function getMaxQuantity(): int
    {
        return min($this->product->getStock(), CartService::MAX_QUANTITY_PER_LINE);
    }

    #[LiveAction]
    public function add(CartService $cart): void
    {
        // La valeur vient du client : on la borne avant tout usage.
        $quantity = max(1, min(CartService::MAX_QUANTITY_PER_LINE, $this->quantity));

        $previous = $this->quantityInCart($cart);
        $effective = $cart->add($this->product, $quantity);

        if (0 === $effective) {
            $this->feedback = 'Produit indisponible';
        } elseif ($effective < $previous + $quantity) {
            $this->feedback = 'Quantité limitée au stock disponible';
        } else {
            $this->feedback = 'Ajouté au panier';
        }

        $this->quantity = 1;
        $this->emit('cart:updated');
    }

    private function quantityInCart(CartService $cart): int
    {
        $id = $this->product->getId()->toRfc4122();
        foreach ($cart->getCart()->lines as $line) {
            if ($line->product->getId()->toRfc4122() === $id) {
                return $line->quantity;
            }
        }

        return 0;
    }
}
