<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Mailer\OrderConfirmationMailer;
use App\Tests\Support\PaiementTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderPaidSubscriberTest extends KernelTestCase
{
    use Factories;
    use PaiementTestTrait;
    use ResetDatabase;

    private function workflow(): WorkflowInterface
    {
        return self::getContainer()->get('state_machine.order_process');
    }

    public function testLeContexteFixturesDecrementeLeStockSansEmail(): void
    {
        self::bootKernel();
        $violon = $this->creerProduit();
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2]]);

        $this->workflow()->apply($commande, 'pay', ['fixtures' => true]);
        self::getContainer()->get(OrderConfirmationMailer::class)->sendScheduled();

        self::assertSame(3, $violon->getStock(), 'Le stock doit être décrémenté même pour les fixtures.');
        self::assertSame(OrderStatus::Paid, $commande->getStatus());
        self::assertEmailCount(0);
    }

    public function testSansContexteLEmailEstProgrammePuisEnvoyeSeulementSurDemande(): void
    {
        self::bootKernel();
        $violon = $this->creerProduit();
        $commande = $this->creerCommande(UserFactory::createOne(), [[$violon, 2]]);
        $mailer = self::getContainer()->get(OrderConfirmationMailer::class);

        $this->workflow()->apply($commande, 'pay');

        self::assertSame(3, $violon->getStock());
        self::assertEmailCount(0, null, 'L\'email est seulement programmé, pas encore envoyé.');

        $mailer->sendScheduled();

        self::assertEmailCount(1);
    }
}
