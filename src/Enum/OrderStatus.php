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

    public function label(): string
    {
        return match ($this) {
            self::Cart => 'Panier',
            self::PendingPayment => 'En attente de paiement',
            self::Paid => 'Payée',
            self::Shipped => 'Expédiée',
            self::Cancelled => 'Annulée',
            self::Refunded => 'Remboursée',
        };
    }

    /** Icône Tabler du statut (jamais le seul porteur de l'information : le libellé reste affiché). */
    public function icon(): string
    {
        return match ($this) {
            self::Cart => 'tabler:shopping-bag',
            self::PendingPayment => 'tabler:hourglass',
            self::Paid => 'tabler:circle-check',
            self::Shipped => 'tabler:truck-delivery',
            self::Cancelled => 'tabler:ban',
            self::Refunded => 'tabler:credit-card-refund',
        };
    }

    /** Ton du badge : `success`, `warning`, `neutral` ou `danger` (correspond à `.badge--<ton>`). */
    public function tone(): string
    {
        return match ($this) {
            self::Cart => 'neutral',
            self::PendingPayment => 'warning',
            self::Paid, self::Shipped => 'success',
            self::Cancelled => 'danger',
            self::Refunded => 'neutral',
        };
    }

    /**
     * Étapes de la frise affichée sur le détail d'une commande. Le parcours nominal va jusqu'à l'expédition ;
     * une commande annulée ou remboursée s'arrête sur son état final (l'historique exact n'est pas conservé :
     * seules les étapes certainement franchies sont montrées).
     *
     * @return list<self>
     */
    public function timeline(): array
    {
        return match ($this) {
            self::Cart, self::PendingPayment, self::Paid, self::Shipped => [self::Cart, self::PendingPayment, self::Paid, self::Shipped],
            self::Cancelled => [self::Cart, self::PendingPayment, self::Cancelled],
            self::Refunded => [self::Cart, self::PendingPayment, self::Paid, self::Refunded],
        };
    }
}
