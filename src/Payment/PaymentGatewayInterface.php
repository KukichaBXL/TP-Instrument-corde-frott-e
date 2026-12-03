<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;

interface PaymentGatewayInterface
{
    /**
     * URL vers laquelle rediriger le client pour payer cette commande (pending_payment).
     */
    public function createPaymentUrl(Order $order): string;
}
