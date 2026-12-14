<?php

declare(strict_types=1);

namespace App\Tests\Mailer;

use App\Enum\Carrier;
use App\Enum\OrderEmail;
use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Mailer\OrderMailer;
use App\Tests\Support\PaiementTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\AbstractLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Translation\Translator;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderMailerTest extends KernelTestCase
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
        $mailer = self::getContainer()->get(OrderMailer::class);

        // Le produit change après la commande : l'email doit rester fidèle au snapshot.
        $violon->setName('Nom modifié');
        $violon->setPriceInCents(99900);

        $mailer->schedule($commande, OrderEmail::Confirmation);
        $mailer->sendScheduled();

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailHeaderSame($email, 'to', $client->getEmail());
        self::assertEmailAddressContains($email, 'from', 'boutique@exemple.test');
        self::assertSame(self::getContainer()->getParameter('app.brand_name'), $email->getFrom()[0]->getName(), "Nom d'expéditeur issu de app.mailer_from.");
        self::assertSame("L'Âme & l'Archet", $email->getFrom()[0]->getName(), 'Le nom de la maison doit être celui de la marque.');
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
        $mailer = self::getContainer()->get(OrderMailer::class);

        $mailer->schedule($commande, OrderEmail::Confirmation);
        $mailer->discardScheduled();
        $mailer->sendScheduled();

        self::assertEmailCount(0);
    }

    public function testResetVideLeTampon(): void
    {
        self::bootKernel();
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]]);
        $mailer = self::getContainer()->get(OrderMailer::class);

        $mailer->schedule($commande, OrderEmail::Confirmation);
        $mailer->reset();
        $mailer->sendScheduled();

        self::assertEmailCount(0);
    }

    /**
     * Régression B1 / B3 : l'échec d'envoi ne se propage pas et le journal ne contient ni message ni adresse.
     */
    public function testUneErreurDEnvoiNEstPasPropageeEtLeLogNeContientNiMessageNiAdresse(): void
    {
        self::bootKernel();
        $client = UserFactory::createOne(['email' => 'secret.client@exemple.test']);
        $commande = $this->creerCommande($client, [[$this->creerProduit(), 1]]);

        $mailerQuiEchoue = new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                throw new \RuntimeException('Échec SMTP pour secret.client@exemple.test');
            }
        };
        $logger = new class extends AbstractLogger {
            /** @var list<array{string, string, array<string, mixed>}> */
            public array $entrees = [];

            public function log(mixed $level, string|\Stringable $message, array $context = []): void
            {
                $this->entrees[] = [(string) $level, (string) $message, $context];
            }
        };
        $mailer = new OrderMailer($mailerQuiEchoue, $logger, 'Boutique <boutique@exemple.test>', new Translator('fr'));

        $mailer->schedule($commande, OrderEmail::Confirmation);
        $mailer->sendScheduled();

        self::assertCount(1, $logger->entrees, 'Un seul log d\'erreur attendu.');
        self::assertSame('error', $logger->entrees[0][0]);
        $journal = json_encode($logger->entrees, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('secret.client@exemple.test', $journal, 'L\'adresse du client ne doit pas être journalisée.');
        self::assertStringNotContainsString('Échec SMTP', $journal, 'Le message de l\'exception ne doit pas être journalisé.');
        self::assertSame(\RuntimeException::class, $logger->entrees[0][2]['exception_class']);
        self::assertSame((string) $commande->getId(), $logger->entrees[0][2]['order']);
    }

    public function testUneErreurDeConstructionDeLEmailEstAussiRattrapee(): void
    {
        self::bootKernel();
        // Adresse invalide : la construction du message lève une exception hors transport.
        $client = UserFactory::createOne(['email' => 'adresse invalide']);
        $commande = $this->creerCommande($client, [[$this->creerProduit(), 1]]);
        $mailer = self::getContainer()->get(OrderMailer::class);

        $mailer->schedule($commande, OrderEmail::Confirmation);
        $mailer->sendScheduled();

        self::assertEmailCount(0);
    }

    public function testLEmailDExpeditionIndiqueTransporteurSuiviEtAdresse(): void
    {
        self::bootKernel();
        $client = UserFactory::createOne();
        $commande = $this->creerCommande($client, [[$this->creerProduit(), 1]], OrderStatus::Shipped);
        $mailer = self::getContainer()->get(OrderMailer::class);

        $mailer->schedule($commande, OrderEmail::Shipped);
        $mailer->sendScheduled();

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailHeaderSame($email, 'to', $client->getEmail());
        self::assertEmailHeaderSame($email, 'subject', 'Votre commande du '.$commande->getCreatedAt()->format('d/m/Y').' a été expédiée');
        $adresse = $commande->getShippingAddress();
        foreach (['Colissimo', (string) $commande->getTrackingNumber(), $adresse->lastName, $adresse->city] as $attendu) {
            self::assertEmailTextBodyContains($email, $attendu);
            self::assertEmailHtmlBodyContains($email, $attendu);
        }
        self::assertEmailTextBodyContains($email, '/mes-commandes/'.$commande->getId()->toRfc4122());
    }

    public function testLEmailDExpeditionEnMainProprePorteLeLibelleSansSuivi(): void
    {
        self::bootKernel();
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]], OrderStatus::Paid);
        $commande->recordShipment(Carrier::HandDelivery, null);
        $mailer = self::getContainer()->get(OrderMailer::class);

        $mailer->schedule($commande, OrderEmail::Shipped);
        $mailer->sendScheduled();

        $email = self::getMailerMessage();
        self::assertEmailTextBodyContains($email, 'Remise en main propre');
        self::assertEmailTextBodyNotContains($email, 'Numéro de suivi');
        self::assertEmailHtmlBodyNotContains($email, 'Numéro de suivi');
    }

    public function testLEmailDAnnulationEtDeRemboursementPortentLeMontantEnCentimesFormate(): void
    {
        self::bootKernel();
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit('Violon A', 29900, 5), 2], [$this->creerProduit('Archet B', 1999, 5), 1]], OrderStatus::Paid);
        $mailer = self::getContainer()->get(OrderMailer::class);

        $mailer->schedule($commande, OrderEmail::Cancelled);
        $mailer->schedule($commande, OrderEmail::Refunded);
        $mailer->sendScheduled();

        self::assertEmailCount(2);
        [$annulation, $remboursement] = self::getMailerMessages();
        $date = $commande->getCreatedAt()->format('d/m/Y');
        self::assertEmailHeaderSame($annulation, 'subject', 'Votre commande du '.$date.' a été annulée');
        self::assertEmailHeaderSame($remboursement, 'subject', 'Remboursement de votre commande du '.$date);
        foreach ([$annulation, $remboursement] as $email) {
            // 2 x 299,00 + 19,99 = 617,99
            self::assertEmailTextBodyContains($email, '617,99');
            self::assertEmailHtmlBodyContains($email, '617,99');
        }
    }

    /**
     * La note interne et le motif de remboursement ne figurent jamais dans les emails destinés au client.
     */
    public function testAucunEmailNeRevelleLaNoteInterneNiLeMotifDeRemboursement(): void
    {
        self::bootKernel();
        $commande = $this->creerCommande(UserFactory::createOne(), [[$this->creerProduit(), 1]], OrderStatus::Refunded);
        $commande->setInternalNote('NOTE-SECRETE-INTERNE');
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::assertSame('Remboursement de démonstration', $commande->getRefundReason(), 'Pré-condition : un motif existe.');
        $mailer = self::getContainer()->get(OrderMailer::class);

        foreach (OrderEmail::cases() as $type) {
            $mailer->schedule($commande, $type);
        }
        $mailer->sendScheduled();

        self::assertEmailCount(\count(OrderEmail::cases()));
        foreach (self::getMailerMessages() as $email) {
            foreach (['NOTE-SECRETE-INTERNE', 'Remboursement de démonstration'] as $secret) {
                self::assertEmailTextBodyNotContains($email, $secret);
                self::assertEmailHtmlBodyNotContains($email, $secret);
            }
        }
    }
}
