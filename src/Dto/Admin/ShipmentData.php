<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use App\Enum\Carrier;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Données d'une expédition : transporteur et numéro de suivi (obligatoire sauf remise en main propre).
 */
final readonly class ShipmentData
{
    public function __construct(
        #[Assert\NotNull(message: 'Veuillez choisir un transporteur.')]
        public ?Carrier $carrier,
        #[Assert\Length(max: 100, maxMessage: 'Le numéro de suivi ne doit pas dépasser {{ limit }} caractères.')]
        #[Assert\Regex(pattern: '/^[A-Za-z0-9 .\-\/]{1,100}$/', message: 'Le numéro de suivi ne peut contenir que des lettres, chiffres, espaces, points, tirets et barres obliques.')]
        public ?string $trackingNumber = null,
    ) {
    }

    #[Assert\Callback]
    public function validateTrackingNumber(ExecutionContextInterface $context): void
    {
        if (null !== $this->carrier && $this->carrier->requiresTrackingNumber() && '' === trim((string) $this->trackingNumber)) {
            $context->buildViolation('Le numéro de suivi est obligatoire pour ce transporteur.')
                ->atPath('trackingNumber')
                ->addViolation();
        }
    }
}
