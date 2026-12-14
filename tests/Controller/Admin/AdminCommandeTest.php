<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\PaiementTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AdminCommandeTest extends WebTestCase
{
    use Factories;
    use PaiementTestTrait;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function commande(OrderStatus $statut): Order
    {
        $produit = ProductFactory::createOne(['priceInCents' => 29900, 'stock' => 5, 'imageFilename' => 'violon.jpg']);

        return $this->creerCommande(UserFactory::createOne(), [[$produit, 1]], $statut);
    }

    /**
     * @return array{Order, string} commande payée et son identifiant RFC 4122 (administrateur connecté)
     */
    private function commandePayeeEtAdminConnecte(): array
    {
        $commande = $this->commande(OrderStatus::Paid);
        $this->client->loginUser(UserFactory::new()->admin()->create());

        return [$commande, $commande->getId()->toRfc4122()];
    }

    public function testNewEditEtDeleteSontRefuses(): void
    {
        $commande = $this->commande(OrderStatus::PendingPayment);
        $id = $commande->getId()->toRfc4122();
        $this->client->loginUser(UserFactory::new()->admin()->create());

        foreach ([['GET', '/admin/order/new'], ['GET', '/admin/order/'.$id.'/edit'], ['POST', '/admin/order/'.$id.'/delete']] as [$methode, $url]) {
            $this->client->request($methode, $url);
            self::assertResponseStatusCodeSame(403, $methode.' '.$url.' doit être refusé.');
        }
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($commande->getId()));
    }

    /**
     * @return iterable<string, array{OrderStatus, list<string>}>
     */
    public static function boutonsParStatut(): iterable
    {
        yield 'en attente de paiement' => [OrderStatus::PendingPayment, ['annuler']];
        yield 'payée' => [OrderStatus::Paid, ['expedier', 'rembourser']];
        yield 'expédiée' => [OrderStatus::Shipped, ['rembourser']];
        yield 'annulée' => [OrderStatus::Cancelled, []];
        yield 'remboursée' => [OrderStatus::Refunded, []];
    }

    /**
     * @param list<string> $attendus opérations dont un lien doit être affiché (ordre alphabétique)
     */
    #[DataProvider('boutonsParStatut')]
    public function testLesBoutonsAffichesDependentDuStatutEtNeProposentJamaisPayer(OrderStatus $statut, array $attendus): void
    {
        $commande = $this->commande($statut);
        $id = $commande->getId()->toRfc4122();
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $crawler = $this->client->request('GET', '/admin/order/'.$id);

        self::assertResponseIsSuccessful();
        $vus = [];
        foreach ($crawler->filter('a[href*="/admin/order/'.$id.'/"]') as $lien) {
            if ($lien instanceof \DOMElement && 1 === preg_match('#/admin/order/[0-9a-f-]{36}/(expedier|annuler|rembourser)#', $lien->getAttribute('href'), $m)) {
                $vus[] = $m[1];
            }
        }
        sort($vus);
        self::assertSame($attendus, array_values(array_unique($vus)), 'Liens d\'opération affichés pour le statut '.$statut->value);
        self::assertStringNotContainsString('/pay', (string) $this->client->getResponse()->getContent(), 'Aucune URL de transition « pay ».');
        self::assertSelectorExists('a[href*="/note"]', 'La note interne est toujours proposée.');
    }

    public function testLesAnciennesRoutesDeTransitionNExistentPlus(): void
    {
        [, $id] = $this->commandePayeeEtAdminConnecte();

        $this->client->request('POST', '/admin/transitions-commande/'.$id.'/ship');

        self::assertResponseStatusCodeSame(404);
    }

    public function testLeFormulaireDExpeditionPorteUnJetonDansLeCorps(): void
    {
        [, $id] = $this->commandePayeeEtAdminConnecte();

        $this->client->request('GET', '/admin/order/'.$id.'/expedier');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form input[name$="[_token]"]');
        self::assertSelectorNotExists('form[action*="_token"]');
    }

    public function testUnJetonInvalideNAppliqueAucuneExpedition(): void
    {
        [$commande, $id] = $this->commandePayeeEtAdminConnecte();

        $this->client->request('POST', '/admin/order/'.$id.'/expedier', ['shipment_form' => ['carrier' => 'colissimo', 'trackingNumber' => 'AB123', '_token' => 'mauvais']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande->getId()), 'Aucune transition sans jeton valide.');
    }

    public function testExpeditionValideEnregistreLeSuiviEtRedirigeVersLeDetail(): void
    {
        [$commande, $id] = $this->commandePayeeEtAdminConnecte();

        $this->client->request('GET', '/admin/order/'.$id.'/expedier');
        $this->client->submitForm('Marquer comme expédiée', [
            'shipment_form[carrier]' => 'colissimo',
            'shipment_form[trackingNumber]' => '6A12345678',
        ]);

        self::assertResponseRedirects();
        self::assertStringContainsString('/admin/order/'.$id, (string) $this->client->getResponse()->headers->get('Location'));
        $enBase = $this->em()->find(Order::class, $commande->getId());
        self::assertSame(OrderStatus::Shipped, $enBase->getStatus());
        self::assertSame('6A12345678', $enBase->getTrackingNumber());
        self::assertNotNull($enBase->getShippedAt());
    }

    public function testExpeditionSansSuiviEstRefuseSaufRemiseEnMainPropre(): void
    {
        [$commande, $id] = $this->commandePayeeEtAdminConnecte();

        $this->client->request('GET', '/admin/order/'.$id.'/expedier');
        $this->client->submitForm('Marquer comme expédiée', ['shipment_form[carrier]' => 'colissimo', 'shipment_form[trackingNumber]' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande->getId()));

        $this->client->submitForm('Marquer comme expédiée', ['shipment_form[carrier]' => 'hand_delivery', 'shipment_form[trackingNumber]' => '']);
        self::assertResponseRedirects();
        self::assertSame(OrderStatus::Shipped, $this->statutEnBase($commande->getId()));
    }

    public function testExpeditionAvecSuiviContenantUnCaractereSpecialEstRefusee(): void
    {
        [$commande, $id] = $this->commandePayeeEtAdminConnecte();

        $this->client->request('GET', '/admin/order/'.$id.'/expedier');
        $this->client->submitForm('Marquer comme expédiée', ['shipment_form[carrier]' => 'colissimo', 'shipment_form[trackingNumber]' => "AB<script>\r\nX"]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande->getId()));
        self::assertNull($this->em()->find(Order::class, $commande->getId())->getTrackingNumber());
    }

    public function testRemboursementAvecMotifSurPlusieursLignesEstRefuse(): void
    {
        [$commande, $id] = $this->commandePayeeEtAdminConnecte();

        $this->client->request('GET', '/admin/order/'.$id.'/rembourser');
        $this->client->submitForm('Confirmer le remboursement', ['refund_form[reason]' => "Ligne 1\nLigne 2"]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande->getId()));
    }

    public function testAnnulationDUneCommandeEnAttente(): void
    {
        $commande = $this->commande(OrderStatus::PendingPayment);
        $id = $commande->getId()->toRfc4122();
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $this->client->request('GET', '/admin/order/'.$id.'/annuler');
        $this->client->submitForm('Confirmer l\'annulation');

        self::assertResponseRedirects();
        self::assertSame(OrderStatus::Cancelled, $this->statutEnBase($commande->getId()));
    }

    public function testRemboursementRemetEnStockParDefaut(): void
    {
        [$commande, $id] = $this->commandePayeeEtAdminConnecte();
        $produit = $this->em()->find(Order::class, $commande->getId())->getItems()->first()->getProduct();
        $stockAvant = $this->stockEnBase($produit->getId());

        $crawler = $this->client->request('GET', '/admin/order/'.$id.'/rembourser');
        self::assertSame('checked', $crawler->filter('input[type="checkbox"]')->attr('checked'), 'La case est cochée par défaut.');
        $this->client->submitForm('Confirmer le remboursement');

        self::assertResponseRedirects();
        self::assertSame(OrderStatus::Refunded, $this->statutEnBase($commande->getId()));
        self::assertSame($stockAvant + 1, $this->stockEnBase($produit->getId()));
    }

    public function testTransitionImpossibleAfficheUnFlashDErreurSansChangerLeStatut(): void
    {
        $commande = $this->commande(OrderStatus::Cancelled);
        $id = $commande->getId()->toRfc4122();
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $this->client->request('GET', '/admin/order/'.$id.'/expedier');

        self::assertResponseRedirects();
        self::assertSame(OrderStatus::Cancelled, $this->statutEnBase($commande->getId()));
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'impossible dans l\'état actuel');
    }

    public function testLaNoteInternePeutEtreEnregistreeEtNEstJamaisVisibleDuClient(): void
    {
        [$commande, $id] = $this->commandePayeeEtAdminConnecte();

        $this->client->request('GET', '/admin/order/'.$id.'/note');
        $this->client->submitForm('Enregistrer la note', ['order_note_form[note]' => 'Client à rappeler']);

        self::assertResponseRedirects();
        self::assertSame('Client à rappeler', $this->em()->find(Order::class, $commande->getId())->getInternalNote());
    }

    /**
     * @return iterable<string, array{string, OrderStatus}> opération et statut où elle est possible
     */
    public static function operationsEtStatutCompatible(): iterable
    {
        yield 'expédier' => ['expedier', OrderStatus::Paid];
        yield 'annuler' => ['annuler', OrderStatus::PendingPayment];
        yield 'rembourser' => ['rembourser', OrderStatus::Shipped];
        yield 'note' => ['note', OrderStatus::Cancelled];
    }

    #[DataProvider('operationsEtStatutCompatible')]
    public function testLesPagesDOperationRepondent200EnGetPourUnStatutCompatible(string $operation, OrderStatus $statut): void
    {
        $commande = $this->commande($statut);
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $this->client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122().'/'.$operation);

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('form input[name$="[_token]"]', 'Le jeton CSRF doit être dans le corps du formulaire.');
    }

    /**
     * @return iterable<string, array{string, OrderStatus}> opération et statut incompatible
     */
    public static function operationsEtStatutIncompatible(): iterable
    {
        yield 'expédier une commande en attente' => ['expedier', OrderStatus::PendingPayment];
        yield 'expédier une commande expédiée' => ['expedier', OrderStatus::Shipped];
        yield 'annuler une commande payée' => ['annuler', OrderStatus::Paid];
        yield 'annuler une commande expédiée' => ['annuler', OrderStatus::Shipped];
        yield 'rembourser une commande en attente' => ['rembourser', OrderStatus::PendingPayment];
        yield 'rembourser une commande remboursée' => ['rembourser', OrderStatus::Refunded];
    }

    #[DataProvider('operationsEtStatutIncompatible')]
    public function testUneOperationIncompatibleRedirigeVersLeDetailAvecUnFlash(string $operation, OrderStatus $statut): void
    {
        $commande = $this->commande($statut);
        $id = $commande->getId()->toRfc4122();
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $this->client->request('GET', '/admin/order/'.$id.'/'.$operation);

        self::assertResponseRedirects();
        self::assertStringContainsString('/admin/order/'.$id, (string) $this->client->getResponse()->headers->get('Location'));
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'impossible dans l\'état actuel');
        self::assertSame($statut, $this->statutEnBase($commande->getId()));
    }

    #[DataProvider('operationsEtStatutCompatible')]
    public function testUnPostSansJetonOuAvecUnJetonInvalideDonne422EtNeChangeRien(string $operation, OrderStatus $statut): void
    {
        $commande = $this->commande($statut);
        $id = $commande->getId()->toRfc4122();
        $this->client->loginUser(UserFactory::new()->admin()->create());
        $nomsDeFormulaire = ['expedier' => 'shipment_form', 'annuler' => 'form', 'rembourser' => 'refund_form', 'note' => 'order_note_form'];
        $champsMetier = ['expedier' => ['carrier' => 'colissimo', 'trackingNumber' => 'AB123'], 'annuler' => [], 'rembourser' => ['reason' => 'x', 'restock' => '1'], 'note' => ['note' => 'Note pirate']];
        $nom = $nomsDeFormulaire[$operation];

        foreach ([[], ['_token' => ''], ['_token' => 'jeton-invalide']] as $jeton) {
            $this->client->request('POST', '/admin/order/'.$id.'/'.$operation, [$nom => $champsMetier[$operation] + $jeton + ['_x' => '1']]);

            self::assertResponseStatusCodeSame(422, 'POST sans jeton valide : '.$operation);
        }

        $enBase = $this->em()->find(Order::class, $commande->getId());
        self::assertSame($statut, $enBase->getStatus(), 'Aucune transition sans jeton valide.');
        self::assertNull($enBase->getInternalNote(), 'Aucune note enregistrée sans jeton valide.');
        self::assertNull($enBase->getRefundReason());
        if (OrderStatus::Shipped !== $statut) {
            self::assertNull($enBase->getShippingCarrier());
        }
    }

    public function testUnTransporteurInconnuEstRefuseEnPost(): void
    {
        [$commande, $id] = $this->commandePayeeEtAdminConnecte();

        $this->client->request('GET', '/admin/order/'.$id.'/expedier');
        $valeurs = $this->client->getCrawler()->selectButton('Marquer comme expédiée')->form()->getPhpValues();
        $valeurs['shipment_form']['trackingNumber'] = 'AB123';
        $valeurs['shipment_form']['carrier'] = 'pigeon_voyageur';
        $this->client->request('POST', '/admin/order/'.$id.'/expedier', $valeurs);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande->getId()));
        self::assertNull($this->em()->find(Order::class, $commande->getId())->getShippingCarrier());
    }

    public function testRemboursementCaseDecocheeNeRemetPasEnStockEtEnregistreLeMotif(): void
    {
        [$commande, $id] = $this->commandePayeeEtAdminConnecte();
        $produit = $this->em()->find(Order::class, $commande->getId())->getItems()->first()->getProduct();
        $stockAvant = $this->stockEnBase($produit->getId());

        $this->client->request('GET', '/admin/order/'.$id.'/rembourser');
        $this->client->submitForm('Confirmer le remboursement', ['refund_form[reason]' => 'Colis perdu', 'refund_form[restock]' => false]);

        self::assertResponseRedirects();
        self::assertSame(OrderStatus::Refunded, $this->statutEnBase($commande->getId()));
        self::assertSame($stockAvant, $this->stockEnBase($produit->getId()), 'Case décochée : stock inchangé.');
        self::assertSame('Colis perdu', $this->em()->find(Order::class, $commande->getId())->getRefundReason());
    }

    public function testLaNotePeutEtreEffaceeEtUneNoteTropLongueEstRefusee(): void
    {
        [$commande, $id] = $this->commandePayeeEtAdminConnecte();
        $em = $this->em();
        $em->find(Order::class, $commande->getId())->setInternalNote('Ancienne note');
        $em->flush();

        $this->client->request('GET', '/admin/order/'.$id.'/note');
        self::assertSelectorExists('textarea', 'La note actuelle est affichée dans un champ.');
        $this->client->submitForm('Enregistrer la note', ['order_note_form[note]' => str_repeat('a', 5001)]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Ancienne note', $this->em()->find(Order::class, $commande->getId())->getInternalNote(), 'Une note de 5001 caractères est refusée.');

        $this->client->request('GET', '/admin/order/'.$id.'/note');
        $this->client->submitForm('Enregistrer la note', ['order_note_form[note]' => '']);
        self::assertResponseRedirects();
        self::assertNull($this->em()->find(Order::class, $commande->getId())->getInternalNote(), 'Une note vide efface la note.');
    }

    public function testUneNoteDe5000CaracteresEstAcceptee(): void
    {
        [$commande, $id] = $this->commandePayeeEtAdminConnecte();

        $this->client->request('GET', '/admin/order/'.$id.'/note');
        $this->client->submitForm('Enregistrer la note', ['order_note_form[note]' => str_repeat('é', 5000)]);

        self::assertResponseRedirects();
        self::assertSame(5000, mb_strlen((string) $this->em()->find(Order::class, $commande->getId())->getInternalNote()));
    }

    public function testUnSimpleClientRecoitUn403EnGetEtEnPostSurLesQuatrePages(): void
    {
        $commande = $this->commande(OrderStatus::Paid);
        $id = $commande->getId()->toRfc4122();
        $this->client->loginUser(UserFactory::createOne());

        foreach (['expedier', 'annuler', 'rembourser', 'note'] as $operation) {
            foreach (['GET', 'POST'] as $methode) {
                $this->client->request($methode, '/admin/order/'.$id.'/'.$operation);

                self::assertResponseStatusCodeSame(403, $methode.' '.$operation);
            }
        }
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($commande->getId()));
    }

    public function testUnAnonymeEstRedirigeVersLaConnexionSurLesQuatrePages(): void
    {
        $commande = $this->commande(OrderStatus::Paid);
        $id = $commande->getId()->toRfc4122();

        foreach (['expedier', 'annuler', 'rembourser', 'note'] as $operation) {
            foreach (['GET', 'POST'] as $methode) {
                $this->client->request($methode, '/admin/order/'.$id.'/'.$operation);

                self::assertResponseRedirects('/connexion', null, $methode.' '.$operation);
            }
        }
    }

    public function testLeDetailAdminAfficheLesNouveauxChamps(): void
    {
        $commande = $this->commande(OrderStatus::Shipped);
        $em = $this->em();
        $commande = $em->find(Order::class, $commande->getId());
        $commande->setInternalNote('Prévenir le transporteur');
        $em->flush();
        $suivi = (string) $commande->getTrackingNumber();
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $this->client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        foreach (['Colissimo', $suivi, 'Prévenir le transporteur', 'Expédiée le', 'Payée le'] as $attendu) {
            self::assertSelectorTextContains('body', $attendu);
        }
    }
}
