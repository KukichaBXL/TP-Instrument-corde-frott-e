<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\UuidV7;

final class UserTest extends TestCase
{
    public function testRoleUserEstToujoursPresent(): void
    {
        self::assertSame(['ROLE_USER'], (new User())->getRoles(), 'Un nouvel utilisateur doit avoir ROLE_USER.');
        self::assertSame(['ROLE_USER'], (new User())->setRoles([])->getRoles(), 'ROLE_USER doit rester présent même avec des rôles vides.');
    }

    public function testRoleUserNEstPasDuplique(): void
    {
        $roles = (new User())->setRoles(['ROLE_ADMIN', 'ROLE_USER'])->getRoles();

        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $roles);
    }

    public function testLesRolesAdditionnelsSontConservesAvecRoleUser(): void
    {
        $roles = (new User())->setRoles(['ROLE_ADMIN'])->getRoles();

        self::assertContains('ROLE_ADMIN', $roles);
        self::assertContains('ROLE_USER', $roles);
    }

    public function testIdentifiantEstLEmailEtIdUuidV7(): void
    {
        $utilisateur = (new User())->setEmail('a@exemple.test');

        self::assertSame('a@exemple.test', $utilisateur->getUserIdentifier());
        self::assertInstanceOf(UuidV7::class, $utilisateur->getId());
    }

    public function testSetEmailNormaliseLaCasseEtLesEspaces(): void
    {
        $utilisateur = (new User())->setEmail('  Camille.DUPONT@Exemple.TEST ');

        self::assertSame('camille.dupont@exemple.test', $utilisateur->getEmail(), "L'e-mail doit être rogné et mis en minuscules.");
        self::assertSame('camille.dupont@exemple.test', $utilisateur->getUserIdentifier());
    }

    public function testSetPendingEmailNormaliseEtAccepteNull(): void
    {
        $utilisateur = (new User())->setPendingEmail(' Nouveau@Exemple.TEST ');

        self::assertSame('nouveau@exemple.test', $utilisateur->getPendingEmail());
        self::assertNull($utilisateur->setPendingEmail(null)->getPendingEmail());
    }

    public function testLeNomCompletEstNullQuandPrenomEtNomSontVides(): void
    {
        self::assertNull((new User())->getFullName(), 'Aucun nom saisi : pas de nom complet.');
        self::assertNull((new User())->setFirstName('   ')->setLastName('')->getFullName(), 'Des noms blancs équivalent à des noms vides.');
    }

    public function testLeNomCompletAssemblePrenomEtNomOuUnSeulDesDeux(): void
    {
        self::assertSame('Camille Dupont', (new User())->setFirstName('Camille')->setLastName('Dupont')->getFullName());
        self::assertSame('Camille', (new User())->setFirstName('Camille')->getFullName(), 'Sans nom, seul le prénom apparaît, sans espace superflu.');
        self::assertSame('Dupont', (new User())->setLastName('Dupont')->getFullName());
    }

    public function testPrenomNomEtTelephoneVidesOuBlancsDeviennentNull(): void
    {
        $utilisateur = (new User())->setFirstName('Camille')->setLastName('Dupont')->setPhone('+32 2 123 45 67');

        $utilisateur->setFirstName('')->setLastName('   ')->setPhone('');

        self::assertNull($utilisateur->getFirstName());
        self::assertNull($utilisateur->getLastName());
        self::assertNull($utilisateur->getPhone());
    }

    public function testPrenomNomEtTelephoneSontRognes(): void
    {
        $utilisateur = (new User())->setFirstName('  Camille ')->setLastName(' Dupont  ')->setPhone(' 0102030405 ');

        self::assertSame('Camille', $utilisateur->getFirstName());
        self::assertSame('Dupont', $utilisateur->getLastName());
        self::assertSame('0102030405', $utilisateur->getPhone());
    }
}
