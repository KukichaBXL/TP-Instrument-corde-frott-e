<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\Cart;
use App\Service\CartService;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Aucune LiveProp : l'état est la session, tout est recalculé côté serveur à chaque rendu.
 */
#[AsLiveComponent]
final class CartLiveComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    private ?Cart $cart = null;

    public function __construct(private readonly CartService $cartService)
    {
    }

    public function getCart(): Cart
    {
        return $this->cart ??= $this->cartService->getCart();
    }

    public function getMaxQuantity(): int
    {
        return CartService::MAX_QUANTITY_PER_LINE;
    }

    #[LiveAction]
    public function increment(#[LiveArg] string $productId): void
    {
        $this->changeQuantity($productId, 1);
    }

    #[LiveAction]
    public function decrement(#[LiveArg] string $productId): void
    {
        $this->changeQuantity($productId, -1);
    }

    #[LiveAction]
    public function remove(#[LiveArg] string $productId): void
    {
        $this->cartService->remove($this->parseId($productId));
        $this->refreshed();
    }

    #[LiveAction]
    public function clear(): void
    {
        $this->cartService->clear();
        $this->refreshed();
    }

    private function changeQuantity(string $productId, int $delta): void
    {
        $uuid = $this->parseId($productId);
        $current = 0;
        foreach ($this->cartService->getCart()->lines as $line) {
            if ($line->product->getId()->equals($uuid)) {
                $current = $line->quantity;
                break;
            }
        }

        // Ligne absente du panier : rien à modifier.
        if ($current > 0) {
            $this->cartService->setQuantity($uuid, $current + $delta);
        }
        $this->refreshed();
    }

    private function parseId(string $productId): Uuid
    {
        if (!Uuid::isValid($productId)) {
            throw new BadRequestHttpException('Identifiant de produit invalide.');
        }

        return Uuid::fromString($productId);
    }

    private function refreshed(): void
    {
        $this->cart = null;
        $this->emit('cart:updated');
    }
}
