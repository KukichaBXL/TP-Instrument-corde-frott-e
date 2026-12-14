<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Transporteur d'une expédition (back-office).
 */
enum Carrier: string
{
    case Colissimo = 'colissimo';
    case Chronopost = 'chronopost';
    case DhlExpress = 'dhl_express';
    case Ups = 'ups';
    case Fedex = 'fedex';
    case SpecialistCarrier = 'specialist_carrier';
    case HandDelivery = 'hand_delivery';

    public function label(): string
    {
        return match ($this) {
            self::Colissimo => 'Colissimo',
            self::Chronopost => 'Chronopost',
            self::DhlExpress => 'DHL Express',
            self::Ups => 'UPS',
            self::Fedex => 'FedEx',
            self::SpecialistCarrier => 'Transporteur spécialisé (instruments)',
            self::HandDelivery => 'Remise en main propre',
        };
    }

    /** Le numéro de suivi est obligatoire sauf pour la remise en main propre. */
    public function requiresTrackingNumber(): bool
    {
        return self::HandDelivery !== $this;
    }
}
