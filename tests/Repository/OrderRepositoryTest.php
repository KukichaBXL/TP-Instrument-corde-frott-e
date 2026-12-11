<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\OrderRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function repository(): OrderRepository
    {
        return self::getContainer()->get(OrderRepository::class);
    }

    public function testFindByCustomerNeRenvoieQueLesCommandesDuClient(): void
    {
        $moi = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 10]);
        $miennes = [
            OrderFactory::new(['customer' => $moi])->withLignes([[$produit, 1]])->withStatut(OrderStatus::PendingPayment)->create(),
            OrderFactory::new(['customer' => $moi])->withLignes([[$produit, 2]])->withStatut(OrderStatus::Paid)->create(),
        ];
        OrderFactory::new(['customer' => $autre])->withLignes([[$produit, 3]])->withStatut(OrderStatus::PendingPayment)->create();

        $resultat = $this->repository()->findByCustomer($moi);

        self::assertCount(2, $resultat, 'Seules les 2 commandes du client doivent être renvoyées.');
        foreach ($resultat as $commande) {
            self::assertTrue($commande->getCustomer()->getId()->equals($moi->getId()), 'Chaque commande doit appartenir au client.');
        }
        $attendus = array_map(static fn ($c): string => $c->getId()->toRfc4122(), $miennes);
        $obtenus = array_map(static fn ($c): string => $c->getId()->toRfc4122(), $resultat);
        sort($attendus);
        sort($obtenus);
        self::assertSame($attendus, $obtenus);
    }

    public function testFindLatestByCustomerRespecteLaLimiteEtLOrdreDecroissant(): void
    {
        $moi = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 10]);
        $commandes = [];
        for ($i = 0; $i < 5; ++$i) {
            $commandes[] = OrderFactory::new(['customer' => $moi])->withLignes([[$produit, 1]])->withStatut(OrderStatus::PendingPayment)->create();
        }
        OrderFactory::new(['customer' => $autre])->withLignes([[$produit, 1]])->withStatut(OrderStatus::PendingPayment)->create();

        $resultat = $this->repository()->findLatestByCustomer($moi, 3);

        self::assertCount(3, $resultat, 'La limite demandée doit être respectée.');
        $ids = array_map(static fn ($c): string => $c->getId()->toRfc4122(), $resultat);
        $attendus = array_map(static fn ($c): string => $c->getId()->toRfc4122(), [$commandes[4], $commandes[3], $commandes[2]]);
        self::assertSame($attendus, $ids, 'Les trois plus récentes, la plus récente en tête.');
    }

    public function testFindLatestByCustomerNeRenvoieRienPourUnClientSansCommande(): void
    {
        self::assertSame([], $this->repository()->findLatestByCustomer(UserFactory::createOne(), 3));
    }

    public function testFindLatestByCustomerAvecUneLimiteSuperieureRenvoieToutesLesCommandes(): void
    {
        $moi = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 10]);
        OrderFactory::new(['customer' => $moi])->withLignes([[$produit, 1]])->withStatut(OrderStatus::PendingPayment)->create();
        OrderFactory::new(['customer' => $moi])->withLignes([[$produit, 1]])->withStatut(OrderStatus::PendingPayment)->create();

        self::assertCount(2, $this->repository()->findLatestByCustomer($moi, 10));
    }

    public function testFindByCustomerClasseLesPlusRecentesDAbord(): void
    {
        $moi = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 10]);
        $premiere = OrderFactory::new(['customer' => $moi])->withLignes([[$produit, 1]])->withStatut(OrderStatus::PendingPayment)->create();
        $deuxieme = OrderFactory::new(['customer' => $moi])->withLignes([[$produit, 1]])->withStatut(OrderStatus::PendingPayment)->create();
        $troisieme = OrderFactory::new(['customer' => $moi])->withLignes([[$produit, 1]])->withStatut(OrderStatus::PendingPayment)->create();

        $ids = array_map(static fn ($c): string => $c->getId()->toRfc4122(), $this->repository()->findByCustomer($moi));

        // createdAt identique à la seconde près : le départage se fait sur l'UUIDv7 décroissant, donc la création la plus récente en tête.
        self::assertSame(
            [$troisieme->getId()->toRfc4122(), $deuxieme->getId()->toRfc4122(), $premiere->getId()->toRfc4122()],
            $ids,
            'Les commandes doivent être triées de la plus récente à la plus ancienne.',
        );
    }

    public function testFindByCustomerRenvoieUneListeVideSansCommande(): void
    {
        $client = UserFactory::createOne();
        OrderFactory::new(['customer' => UserFactory::createOne()])
            ->withLignes([[ProductFactory::createOne(['stock' => 3]), 1]])->withStatut(OrderStatus::PendingPayment)->create();

        self::assertSame([], $this->repository()->findByCustomer($client));
    }
}
