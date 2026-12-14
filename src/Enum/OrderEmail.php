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

    /** Clé de traduction du sujet (paramètre `date` : date de la commande, `jj/mm/aaaa`). */
    public function subjectKey(): string
    {
        return 'email.order_'.$this->value.'.subject';
    }

    /**
     * @return array{date: string}
     */
    public function subjectParameters(Order $order): array
    {
        return ['date' => $order->getCreatedAt()->format('d/m/Y')];
    }
}
