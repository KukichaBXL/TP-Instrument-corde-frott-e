<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Aides communes aux tests du back-office.
 */
trait AdminTestTrait
{
    /**
     * Dépose un jeton CSRF connu dans la session du client connecté (comme le ferait le rendu d'une page).
     */
    private function injecterJeton(KernelBrowser $client, string $idJeton, string $valeur): void
    {
        $cookie = $client->getCookieJar()->get('MOCKSESSID');
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->setId($cookie->getValue());
        $session->start();
        $session->set('_csrf/'.$idJeton, $valeur);
        $session->save();
    }
}
