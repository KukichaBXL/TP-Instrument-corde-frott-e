<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * Résultat rapporté par la passerelle (la valeur sert de segment d'URL au contrôleur factice).
 */
enum PaymentResult: string
{
    case Success = 'succes';
    case Failure = 'echec';
    case Abandon = 'abandon';
}
