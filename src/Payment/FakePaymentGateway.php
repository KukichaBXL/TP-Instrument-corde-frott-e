<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Passerelle de simulation interne : redirige vers l'écran de paiement factice.
 */
final class FakePaymentGateway implements PaymentGatewayInterface
{
    public function __construct(private readonly UrlGeneratorInterface $urlGenerator)
    {
    }

    public function createPaymentUrl(Order $order): string
    {
        return $this->urlGenerator->generate('app_fake_payment_show', ['id' => $order->getId()]);
    }
}
