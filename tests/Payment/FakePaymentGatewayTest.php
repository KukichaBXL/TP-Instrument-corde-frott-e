<?php

declare(strict_types=1);

namespace App\Tests\Payment;

use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Payment\FakePaymentGateway;
use App\Payment\PaymentGatewayInterface;
use App\Tests\Support\PaiementTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class FakePaymentGatewayTest extends KernelTestCase
{
    use Factories;
    use PaiementTestTrait;
    use ResetDatabase;

    public function testLInterfaceEstResolueVersLaPasserelleFactice(): void
    {
        self::bootKernel();

        self::assertInstanceOf(
            FakePaymentGateway::class,
            self::getContainer()->get(PaymentGatewayInterface::class),
            'L\'alias de passerelle doit pointer vers la passerelle factice.',
        );
    }

    public function testLUrlDePaiementPointeVersLEcranFactice(): void
    {
        self::bootKernel();
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]]);

        $url = self::getContainer()->get(PaymentGatewayInterface::class)->createPaymentUrl($commande);

        self::assertSame('/paiement-factice/'.$commande->getId()->toRfc4122(), $url, 'L\'URL doit être relative et interne.');
        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus(), 'Démarrer le paiement ne modifie pas la commande.');
    }
}
