<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Statuts d'une commande ; les valeurs correspondent aux places du workflow `order_process`.
 */
enum OrderStatus: string
{
    case Cart = 'cart';
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';
}
