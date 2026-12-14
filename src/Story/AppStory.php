<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\Product;
use App\Enum\ContactRequestStatus;
use App\Enum\OrderStatus;
use App\Factory\AddressFactory;
use App\Factory\ContactRequestFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Données de démo : comptes connus (admin `admin@admin.com` / `Webdev2026`, client `client@exemple.test` / `demo1234`), catalogue et commandes à divers statuts.
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    public function build(): void
    {
        UserFactory::new()->admin()->create();
        $client = UserFactory::createOne(['email' => 'client@exemple.test']);
        $clients = UserFactory::createMany(3);

        /** @var list<Product> $produits */
        $produits = [];
        foreach (ProductFactory::catalogue() as $fiche) {
            $fiche['imageFilename'] = ProductFactory::new()->installerImage($fiche['image'], $fiche['category']);
            unset($fiche['image']);
            $produits[] = ProductFactory::createOne($fiche);
        }

        // Carnet d'adresses de démo : une adresse par défaut par compte, une seconde pour le client de démo.
        $adresses = [];
        foreach ([$client, ...$clients] as $utilisateur) {
            $adresses[$utilisateur->getEmail()] = AddressFactory::new([
                'owner' => $utilisateur,
                'firstName' => 'Camille',
                'lastName' => 'Dupont',
            ])->parDefaut()->create();
        }
        AddressFactory::createOne([
            'owner' => $client,
            'label' => 'Atelier',
            'firstName' => 'Camille',
            'lastName' => 'Dupont',
            'company' => 'Quatuor des Marolles',
            'line1' => '8, rue Haute',
            'postalCode' => '1000',
            'city' => 'Bruxelles',
            'countryCode' => 'BE',
        ]);

        // Quelques commandes (lignes avec des produits distincts) dont le statut varie.
        $plan = [
            [$client, OrderStatus::Cart, [[0, 1], [11, 2]]],
            [$client, OrderStatus::Paid, [[5, 1], [9, 1]]],
            [$client, OrderStatus::Shipped, [[3, 1], [12, 3]]],
            [$clients[0], OrderStatus::PendingPayment, [[1, 1]]],
            [$clients[1], OrderStatus::Cancelled, [[7, 1]]],
            [$clients[2], OrderStatus::Refunded, [[13, 2], [14, 1]]],
        ];

        foreach ($plan as [$utilisateur, $statut, $lignes]) {
            OrderFactory::new(['customer' => $utilisateur])
                ->livreeA($adresses[$utilisateur->getEmail()])
                ->withLignes(array_map(static fn (array $l): array => [$produits[$l[0]], $l[1]], $lignes))
                ->withStatut($statut)
                ->create();
        }

        // Messages de contact de démo : statuts variés, un lié au client de démo.
        ContactRequestFactory::new([
            'customer' => $client,
            'name' => 'Camille Dupont',
            'email' => $client->getEmail(),
            'subject' => 'Expertise',
            'message' => 'Bonjour, je souhaiterais faire expertiser un violon de famille. Quelles sont vos disponibilités ?',
        ])->create();
        ContactRequestFactory::new()->withStatut(ContactRequestStatus::New)->create();
        ContactRequestFactory::new()->withStatut(ContactRequestStatus::Read)->create();
        ContactRequestFactory::new()->withStatut(ContactRequestStatus::Processed)->create();
    }
}
