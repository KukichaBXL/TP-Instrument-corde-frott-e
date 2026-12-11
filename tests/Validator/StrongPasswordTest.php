<?php

declare(strict_types=1);

namespace App\Tests\Validator;

use App\Validator\StrongPassword;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class StrongPasswordTest extends KernelTestCase
{
    private function validateur(): ValidatorInterface
    {
        return self::getContainer()->get(ValidatorInterface::class);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function motsDePasseRefuses(): iterable
    {
        yield 'huit espaces' => ['        '];
        yield 'neuf caractères' => ['abcd3fgh9'];
        yield 'vide' => [''];
        yield 'dix fois le même caractère' => ['aaaaaaaaaa'];
        yield 'douze caractères mélangés mais jugés faibles (constat : heuristique de PasswordStrength)' => ['Vx7!qm2#LpZ9'];
        yield 'mot de passe de démo admin (Webdev2026), jugé faible' => ['Webdev2026'];
        yield 'suite répétée' => ['abababababab'];
        yield 'dix espaces' => ['          '];
    }

    #[DataProvider('motsDePasseRefuses')]
    public function testLesMotsDePasseFaiblesSontRefuses(string $motDePasse): void
    {
        $violations = $this->validateur()->validate($motDePasse, new StrongPassword());

        self::assertGreaterThan(0, \count($violations), \sprintf('Le mot de passe « %s » doit être refusé.', $motDePasse));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function motsDePasseAcceptes(): iterable
    {
        yield 'phrase de passe' => ['motdepasse-solide'];
        yield 'phrase avec majuscules et chiffres' => ['Quatuor-a-cordes-2026'];
    }

    #[DataProvider('motsDePasseAcceptes')]
    public function testLesMotsDePasseCorrectsSontAcceptes(string $motDePasse): void
    {
        $violations = $this->validateur()->validate($motDePasse, new StrongPassword());

        self::assertCount(0, $violations, \sprintf('Le mot de passe « %s » doit être accepté.', $motDePasse));
    }

    public function testLeMessageDeLongueurMentionLeMinimumDeDixCaracteres(): void
    {
        $violations = $this->validateur()->validate('court', new StrongPassword());

        $messages = array_map(static fn ($v): string => (string) $v->getMessage(), iterator_to_array($violations));
        self::assertContains('Le mot de passe doit contenir au moins 10 caractères.', $messages);
    }
}
