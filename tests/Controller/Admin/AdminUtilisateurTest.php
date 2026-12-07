<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\User;
use App\Factory\UserFactory;
use App\Tests\Support\AdminTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AdminUtilisateurTest extends WebTestCase
{
    use AdminTestTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /**
     * @return list<string>
     */
    private function rolesEnBase(string $email): array
    {
        $gestionnaire = self::getContainer()->get('doctrine')->getManager();
        $gestionnaire->clear();

        return $gestionnaire->getRepository(User::class)->findOneBy(['email' => $email])->getRoles();
    }

    public function testLaCreationDUnUtilisateurEstRefusee(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $this->client->request('GET', '/admin/user/new');

        self::assertResponseStatusCodeSame(403, 'La création d\'utilisateur est désactivée.');
    }

    public function testLaSuppressionDUnUtilisateurEstRefusee(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $cible = UserFactory::createOne(['email' => 'cible@exemple.test']);
        $this->client->loginUser($admin);
        $this->injecterJeton($this->client, 'ea-delete-App\Controller\Admin\UserCrudController', 'jeton-de-test');

        $this->client->request('POST', '/admin/user/'.$cible->getId()->toRfc4122().'/delete', ['token' => 'jeton-de-test']);

        self::assertResponseStatusCodeSame(403, 'La suppression d\'utilisateur est désactivée.');
        self::assertSame(['ROLE_USER'], $this->rolesEnBase('cible@exemple.test'), 'Le compte doit toujours exister.');
    }

    public function testLAdminPeutPromouvoirUnAutreCompteEnAdministrateur(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());
        $cible = UserFactory::createOne(['email' => 'futur.admin@exemple.test']);

        $crawler = $this->client->request('GET', '/admin/user/'.$cible->getId()->toRfc4122().'/edit');
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form[name="User"]')->form();
        $formulaire['User[roles]'][0]->tick();
        $this->client->submit($formulaire);

        self::assertResponseRedirects();
        self::assertContains('ROLE_ADMIN', $this->rolesEnBase('futur.admin@exemple.test'), 'Le compte doit être promu administrateur.');
    }

    public function testUneSoumissionForceeSurSaPropreFicheNeRetirePasRoleAdmin(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $this->client->loginUser($admin);

        $crawler = $this->client->request('GET', '/admin/user/'.$admin->getId()->toRfc4122().'/edit');
        self::assertResponseIsSuccessful();

        // Soumission forcée : on envoie explicitement une liste de rôles vide.
        $formulaire = $crawler->filter('form[name="User"]')->form();
        $valeurs = $formulaire->getPhpValues();
        $valeurs['User']['roles'] = [];
        $this->client->request($formulaire->getMethod(), $formulaire->getUri(), $valeurs);

        self::assertContains('ROLE_ADMIN', $this->rolesEnBase(UserFactory::ADMIN_EMAIL), 'L\'administrateur doit conserver ROLE_ADMIN.');
    }
}
