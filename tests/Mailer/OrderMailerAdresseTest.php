<?php

declare(strict_types=1);

namespace App\Tests\Mailer;

use App\Entity\Order;
use App\Enum\OrderEmail;
use App\Enum\OrderStatus;
use App\Factory\AddressFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Mailer\OrderMailer;
use App\Tests\Support\CommandeSansAdresseTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * L'email de confirmation reprend l'adresse de livraison figée de la commande.
 */
final class OrderMailerAdresseTest extends KernelTestCase
{
    use CommandeSansAdresseTestTrait;
    use Factories;
    use ResetDatabase;

    private function commande(string $rue = '8, rue Haute'): Order
    {
        $client = UserFactory::createOne();
        $adresse = AddressFactory::createOne([
            'owner' => $client,
            'firstName' => 'Camille',
            'lastName' => 'Dupont',
            'line1' => $rue,
            'postalCode' => '1000',
            'city' => 'Bruxelles',
            'countryCode' => 'BE',
        ]);
        $produit = ProductFactory::createOne(['stock' => 5, 'imageFilename' => 'violon.jpg']);

        return OrderFactory::new(['customer' => $client])->livreeA($adresse)->withLignes([[$produit, 1]])->withStatut(OrderStatus::Paid)->create();
    }

    private function envoyer(Order $commande): void
    {
        $mailer = self::getContainer()->get(OrderMailer::class);
        $mailer->schedule($commande, OrderEmail::Confirmation);
        $mailer->sendScheduled();
    }

    public function testLEmailHtmlEtTexteContiennentLAdresseDeLivraison(): void
    {
        self::bootKernel();
        $commande = $this->commande();

        $this->envoyer($commande);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        foreach (['Camille Dupont', '8, rue Haute', '1000 Bruxelles', 'Belgique'] as $attendu) {
            self::assertEmailHtmlBodyContains($email, $attendu);
            self::assertEmailTextBodyContains($email, $attendu);
        }
        self::assertEmailHtmlBodyContains($email, 'Livraison');
        self::assertEmailTextBodyContains($email, 'Livraison :');
    }

    public function testLEmailHtmlEchappeUneAdresseMalveillante(): void
    {
        self::bootKernel();
        $commande = $this->commande('<script>alert(1)</script>');

        $this->envoyer($commande);

        $email = self::getMailerMessage();
        self::assertEmailHtmlBodyNotContains($email, '<script>alert(1)</script>');
        self::assertEmailHtmlBodyContains($email, '&lt;script&gt;alert(1)&lt;/script&gt;');
    }

    public function testUneCommandeSansAdresseEnvoieLEmailSansBlocLivraison(): void
    {
        self::bootKernel();
        $commande = $this->commande();
        $idCommande = $commande->getId();
        $this->effacerAdresseDeLivraison($commande);
        $commande = self::getContainer()->get(EntityManagerInterface::class)->find(Order::class, $idCommande);

        $this->envoyer($commande);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailHtmlBodyNotContains($email, 'Livraison');
        self::assertEmailTextBodyNotContains($email, 'Livraison :');
    }
}
