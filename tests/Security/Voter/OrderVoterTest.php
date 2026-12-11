<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Order;
use App\Entity\User;
use App\Security\Voter\OrderVoter;
use App\Tests\Support\AdresseTestTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class OrderVoterTest extends TestCase
{
    use AdresseTestTrait;

    private function utilisateur(): User
    {
        return (new User())->setEmail(uniqid('u', true).'@exemple.test');
    }

    public function testLeProprietairePeutVoirSaCommande(): void
    {
        $client = $this->utilisateur();
        $token = new UsernamePasswordToken($client, 'main', []);

        self::assertSame(VoterInterface::ACCESS_GRANTED, (new OrderVoter())->vote($token, new Order($client, self::adresse()), [OrderVoter::VIEW]), 'Le propriétaire doit avoir accès.');
    }

    public function testUnAutreClientNePeutPasVoirLaCommande(): void
    {
        $token = new UsernamePasswordToken($this->utilisateur(), 'main', []);

        self::assertSame(VoterInterface::ACCESS_DENIED, (new OrderVoter())->vote($token, new Order($this->utilisateur(), self::adresse()), [OrderVoter::VIEW]), 'Un autre client doit être refusé.');
    }

    public function testUnAnonymeEstRefuse(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, (new OrderVoter())->vote(new NullToken(), new Order($this->utilisateur(), self::adresse()), [OrderVoter::VIEW]), 'Un anonyme doit être refusé.');
    }

    public function testUnAttributNonSupporteProvoqueUneAbstention(): void
    {
        $client = $this->utilisateur();
        $token = new UsernamePasswordToken($client, 'main', []);

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, (new OrderVoter())->vote($token, new Order($client, self::adresse()), ['ORDER_EDIT']), 'Un attribut inconnu doit donner une abstention.');
    }

    public function testUnSujetNonSupporteProvoqueUneAbstention(): void
    {
        $token = new UsernamePasswordToken($this->utilisateur(), 'main', []);

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, (new OrderVoter())->vote($token, new \stdClass(), [OrderVoter::VIEW]), "Un sujet qui n'est pas une commande doit donner une abstention.");
    }
}
