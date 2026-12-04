<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Product;
use App\Service\CartService;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\BrowserKit\Cookie;

/**
 * Lecture / écriture du panier dans la session du client de test.
 */
trait PanierTestTrait
{
    /**
     * Dépose un panier [produit, quantité] dans la session du client (la crée si besoin).
     *
     * @param list<array{Product, int}> $lignes
     */
    private function remplirPanier(KernelBrowser $client, array $lignes): void
    {
        $panier = [];
        foreach ($lignes as [$produit, $quantite]) {
            $panier[$produit->getId()->toRfc4122()] = $quantite;
        }
        $this->ecrireSession($client, CartService::SESSION_KEY, $panier);
    }

    /**
     * @return array<string, int>
     */
    private function lirePanier(KernelBrowser $client): array
    {
        $cookie = $client->getCookieJar()->get('MOCKSESSID');
        if (null === $cookie) {
            return [];
        }
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->setId($cookie->getValue());
        $session->start();

        return $session->get(CartService::SESSION_KEY, []);
    }

    private function ecrireSession(KernelBrowser $client, string $cle, mixed $valeur): void
    {
        $cookie = $client->getCookieJar()->get('MOCKSESSID');
        $session = self::getContainer()->get('session.factory')->createSession();
        if (null !== $cookie) {
            $session->setId($cookie->getValue());
        }
        $session->start();
        $session->set($cle, $valeur);
        $session->save();
        $client->getCookieJar()->set(new Cookie('MOCKSESSID', $session->getId()));
    }
}
