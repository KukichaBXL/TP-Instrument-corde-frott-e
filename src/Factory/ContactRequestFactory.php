<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\ContactRequest;
use App\Enum\ContactRequestStatus;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Messages de contact de démo.
 *
 * @extends PersistentObjectFactory<ContactRequest>
 */
final class ContactRequestFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return ContactRequest::class;
    }

    public function withStatut(ContactRequestStatus $statut): static
    {
        return $this->afterInstantiate(static function (ContactRequest $request) use ($statut): void {
            $request->changeStatus($statut);
        });
    }

    protected function defaults(): array
    {
        return [
            'name' => self::faker()->name(),
            'email' => self::faker()->safeEmail(),
            'subject' => self::faker()->randomElement(['Renseignement', 'Expertise', 'Entretien et réglage', 'Location', 'Autre']),
            'message' => self::faker()->realText(200),
        ];
    }
}
