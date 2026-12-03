<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
final class CartCounterComponent
{
    use DefaultActionTrait;

    public function __construct(private readonly CartService $cartService)
    {
    }

    public function getCount(): int
    {
        return $this->cartService->getTotalQuantity();
    }

    /** Le re-rendu déclenché par l'événement suffit à actualiser le compteur. */
    #[LiveListener('cart:updated')]
    public function refresh(): void
    {
    }
}
