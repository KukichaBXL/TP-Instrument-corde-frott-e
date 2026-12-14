<?php

declare(strict_types=1);

namespace App\Enum;

use App\Entity\Order;

/**
 * Emails transactionnels liés à une commande.
 */
enum OrderEmail: string
{
    case Confirmation = 'confirmation';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    /** Chemin des gabarits, sans extension (`.html.twig` et `.txt.twig`). */
    public function template(): string
    {
        return 'emails/order_'.$this->value;
    }

    public function subject(Order $order): string
    {
        $date = $order->getCreatedAt()->format('d/m/Y');

        return match ($this) {
            self::Confirmation => 'Confirmation de votre commande du '.$date,
            self::Shipped => 'Votre commande du '.$date.' a été expédiée',
            self::Cancelled => 'Votre commande du '.$date.' a été annulée',
            self::Refunded => 'Remboursement de votre commande du '.$date,
        };
    }
}
