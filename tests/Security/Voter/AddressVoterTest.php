<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Address;
use App\Entity\User;
use App\Security\Voter\AddressVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class AddressVoterTest extends TestCase
{
    private function utilisateur(): User
    {
        return (new User())->setEmail(uniqid('u', true).'@exemple.test');
    }

    public function testLeProprietairePeutModifierEtSupprimerSonAdresse(): void
    {
        $client = $this->utilisateur();
        $token = new UsernamePasswordToken($client, 'main', []);
        $adresse = new Address($client);

        foreach ([AddressVoter::EDIT, AddressVoter::DELETE] as $attribut) {
            self::assertSame(VoterInterface::ACCESS_GRANTED, (new AddressVoter())->vote($token, $adresse, [$attribut]), $attribut.' : le propriétaire doit avoir accès.');
        }
    }

    public function testUnAutreClientEstRefuse(): void
    {
        $token = new UsernamePasswordToken($this->utilisateur(), 'main', []);
        $adresse = new Address($this->utilisateur());

        foreach ([AddressVoter::EDIT, AddressVoter::DELETE] as $attribut) {
            self::assertSame(VoterInterface::ACCESS_DENIED, (new AddressVoter())->vote($token, $adresse, [$attribut]), $attribut.' : un autre client doit être refusé.');
        }
    }

    public function testUnAnonymeEstRefuse(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, (new AddressVoter())->vote(new NullToken(), new Address($this->utilisateur()), [AddressVoter::EDIT]));
    }

    public function testUnAttributOuUnSujetNonSupportesProvoquentUneAbstention(): void
    {
        $client = $this->utilisateur();
        $token = new UsernamePasswordToken($client, 'main', []);

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, (new AddressVoter())->vote($token, new Address($client), ['ADDRESS_VIEW']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, (new AddressVoter())->vote($token, new \stdClass(), [AddressVoter::EDIT]));
    }
}
