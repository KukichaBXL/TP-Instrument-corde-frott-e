<?php

declare(strict_types=1);

namespace App\Tests\Mailer;

use App\Factory\UserFactory;
use App\Mailer\OrderConfirmationMailer;
use App\Tests\Support\PaiementTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderConfirmationMailerTest extends KernelTestCase
{
    use Factories;
    use PaiementTestTrait;
    use ResetDatabase;

    public function testLEmailContientLeSnapshotEtLesBonnesAdresses(): void
    {
        self::bootKernel();
        $client = UserFactory::createOne();
        $violon = $this->creerProduit('Violon A', 29900, 5);
        $archet = $this->creerProduit('Archet B', 1999, 5);
        $commande = $this->creerCommande($client, [[$violon, 2], [$archet, 1]]);
        $mailer = self::getContainer()->get(OrderConfirmationMailer::class);

        // Le produit change après la commande : l'email doit rester fidèle au snapshot.
        $violon->setName('Nom modifié');
        $violon->setPriceInCents(99900);

        $mailer->schedule($commande);
        $mailer->sendScheduled();

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailHeaderSame($email, 'to', $client->getEmail());
        self::assertEmailAddressContains($email, 'from', 'boutique@exemple.test');
        self::assertSame('Boutique cordes frottées', $email->getFrom()[0]->getName(), "Nom d'expéditeur issu de app.mailer_from.");
        self::assertEmailHeaderSame($email, 'subject', 'Confirmation de votre commande du '.$commande->getCreatedAt()->format('d/m/Y'));
        foreach (['Violon A', 'Archet B', '299,00', '598,00', '19,99', '617,99'] as $attendu) {
            self::assertEmailTextBodyContains($email, $attendu);
            self::assertEmailHtmlBodyContains($email, $attendu);
        }
        self::assertEmailTextBodyNotContains($email, 'Nom modifié');
        self::assertEmailHtmlBodyNotContains($email, '999,00');
        self::assertEmailTextBodyContains($email, '/mes-commandes/'.$commande->getId()->toRfc4122());
    }

    public function testDiscardScheduledNEnvoieRien(): void
    {
        self::bootKernel();
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]]);
        $mailer = self::getContainer()->get(OrderConfirmationMailer::class);

        $mailer->schedule($commande);
        $mailer->discardScheduled();
        $mailer->sendScheduled();

        self::assertEmailCount(0);
    }

    public function testResetVideLeTampon(): void
    {
        self::bootKernel();
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]]);
        $mailer = self::getContainer()->get(OrderConfirmationMailer::class);

        $mailer->schedule($commande);
        $mailer->reset();
        $mailer->sendScheduled();

        self::assertEmailCount(0);
    }
}
