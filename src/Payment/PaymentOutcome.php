<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * Issue du traitement d'un résultat de paiement par PaymentResultHandler.
 */
enum PaymentOutcome
{
    case Paid;
    case Failed;
    case Cancelled;
    case OutOfStock;
    case NotPayable;
}
