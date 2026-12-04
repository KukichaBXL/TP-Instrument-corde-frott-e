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
}
