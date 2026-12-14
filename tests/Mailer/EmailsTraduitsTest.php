<?php

declare(strict_types=1);

namespace App\Tests\Mailer;

use App\Enum\OrderEmail;
use App\Factory\UserFactory;
use App\Mailer\OrderMailer;
use App\Tests\Support\PaiementTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Les emails destinés au client suivent la langue du compte (`User.locale`), pas celle de la requête.
 */
final class EmailsTraduitsTest extends KernelTestCase
{
    use Factories;
    use PaiementTestTrait;
    use ResetDatabase;

    public function testLEmailDeConfirmationEstEnAnglaisPourUnClientAnglophone(): void
    {
        self::bootKernel();
        $client = UserFactory::createOne(['locale' => 'en']);
        $commande = $this->creerCommande($client, [[$this->creerProduit('Violon A', 29900), 2]]);

        $mailer = self::getContainer()->get(OrderMailer::class);
        $mailer->schedule($commande, OrderEmail::Confirmation);
        $mailer->sendScheduled();

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailHeaderSame($email, 'subject', 'Confirmation of your order of '.$commande->getCreatedAt()->format('d/m/Y'));
        foreach (['Thank you for your order', 'Unit price', '€299.00', '€598.00'] as $attendu) {
            self::assertEmailHtmlBodyContains($email, $attendu);
        }
        self::assertEmailTextBodyContains($email, 'Thank you for your order');
        self::assertEmailTextBodyContains($email, '€598.00');
        self::assertEmailTextBodyNotContains($email, 'Merci pour votre commande');
        self::assertEmailHtmlBodyNotContains($email, 'Merci pour votre commande');
    }

    public function testLEmailResteEnFrancaisPourUnClientFrancophone(): void
    {
        self::bootKernel();
        $client = UserFactory::createOne();
        $commande = $this->creerCommande($client, [[$this->creerProduit(), 1]]);

        $mailer = self::getContainer()->get(OrderMailer::class);
        $mailer->schedule($commande, OrderEmail::Confirmation);
        $mailer->sendScheduled();

        $email = self::getMailerMessage();
        self::assertEmailHeaderSame($email, 'subject', 'Confirmation de votre commande du '.$commande->getCreatedAt()->format('d/m/Y'));
        self::assertEmailHtmlBodyContains($email, 'Merci pour votre commande');
    }

    public function testLEmailDAnnulationEtDeRemboursementSontEnAnglais(): void
    {
        self::bootKernel();
        $client = UserFactory::createOne(['locale' => 'en']);
        $commande = $this->creerCommande($client, [[$this->creerProduit('Violon A', 29900), 1]]);
        $date = $commande->getCreatedAt()->format('d/m/Y');

        $mailer = self::getContainer()->get(OrderMailer::class);
        $mailer->schedule($commande, OrderEmail::Cancelled);
        $mailer->schedule($commande, OrderEmail::Refunded);
        $mailer->sendScheduled();

        self::assertEmailCount(2);
        $annulation = self::getMailerMessage(0);
        $remboursement = self::getMailerMessage(1);
        self::assertEmailHeaderSame($annulation, 'subject', 'Your order of '.$date.' has been cancelled');
        self::assertEmailHtmlBodyContains($annulation, 'You will not be charged.');
        self::assertEmailHeaderSame($remboursement, 'subject', 'Refund of your order of '.$date);
        self::assertEmailTextBodyContains($remboursement, 'has been refunded in the amount of €299.00.');
    }
}
