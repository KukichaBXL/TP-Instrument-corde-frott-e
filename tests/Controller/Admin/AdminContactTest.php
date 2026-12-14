<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\ContactRequest;
use App\Enum\ContactRequestStatus;
use App\Factory\ContactRequestFactory;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AdminContactTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testUnClientRecoitUn403(): void
    {
        $message = ContactRequestFactory::createOne();
        $this->client->loginUser(UserFactory::createOne());

        foreach (['/admin/contact-request', '/admin/contact-request/'.$message->getId()] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
    }

    public function testLIndexAfficheLeBadgeDeStatutEtLeCompteurDuMenu(): void
    {
        ContactRequestFactory::createOne(['name' => 'Lecteur Un']);
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $this->client->request('GET', '/admin/contact-request');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Lecteur Un');
        self::assertSelectorExists('.adm-badge--new');
    }

    public function testOuvrirLeDetailPasseUnMessageNouveauEnLu(): void
    {
        $message = ContactRequestFactory::createOne(['message' => 'Texte complet du message de test.']);
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $this->client->request('GET', '/admin/contact-request/'.$message->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Texte complet du message de test.');
        self::getContainer()->get('doctrine')->getManager()->clear();
        $recharge = self::getContainer()->get('doctrine')->getRepository(ContactRequest::class)->find($message->getId());
        self::assertSame(ContactRequestStatus::Read, $recharge?->getStatus());
    }

    public function testLeStatutSeulEstEditableEtLaCreationEstInterdite(): void
    {
        $message = ContactRequestFactory::createOne();
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $crawler = $this->client->request('GET', '/admin/contact-request/'.$message->getId().'/edit');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('form[name="ContactRequest"] select'), 'Un seul champ (le statut) est éditable.');
        self::assertCount(0, $crawler->filter('form[name="ContactRequest"] textarea, form[name="ContactRequest"] input[type="text"], form[name="ContactRequest"] input[type="email"]'));

        $this->client->request('GET', '/admin/contact-request/new');
        self::assertResponseStatusCodeSame(403);
    }
}
