<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Dto\Admin\OrderNoteData;
use App\Entity\Order;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Met à jour la note interne unique d'une commande (jamais visible du client).
 * N'altère ni le statut ni aucune autre donnée : pas de verrou nécessaire.
 */
final class OrderNoteUpdater
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function update(Order $order, OrderNoteData $data): void
    {
        $order->setInternalNote($data->note);
        $this->entityManager->flush();
    }
}
