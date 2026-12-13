<?php

declare(strict_types=1);

namespace App\Service\Account;

/**
 * Issue de la confirmation d'un changement d'adresse e-mail.
 */
enum EmailChangeResult
{
    case Confirmed;
    /** Lien invalide, expiré, déjà utilisé ou remplacé par une demande plus récente. */
    case Invalid;
    /** L'adresse demandée est devenue celle d'un autre compte entre-temps. */
    case Taken;
}
