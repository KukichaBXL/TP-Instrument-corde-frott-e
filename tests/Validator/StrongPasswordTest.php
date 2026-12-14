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
        yield 'vide' => [''];
        yield 'trop court (sept caractères)' => ['abcd1!x'];
        yield 'huit espaces' => ['        '];
        yield 'sans chiffre' => ['abcdefgh!'];
        yield 'sans caractère spécial' => ['abcdefg1'];
        yield 'espaces et chiffre seulement' => ['abc 1234'];
        yield 'lettres accentuées et chiffre sans spécial' => ['éèàùç123'];
        yield 'mot de passe de démo admin (Webdev2026), sans spécial' => ['Webdev2026'];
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
        yield 'minimal valide' => ['abcdef1!'];
        yield 'accents acceptés comme lettres' => ['éèàùç1!x'];
        yield 'répétitions autorisées' => ['aaaaaaa1!'];
        yield 'phrase de passe' => ['Quatuor-a-cordes-2026'];
        yield 'tiret bas comme spécial' => ['abcdefg_1'];
    }

    #[DataProvider('motsDePasseAcceptes')]
    public function testLesMotsDePasseCorrectsSontAcceptes(string $motDePasse): void
    {
        $violations = $this->validateur()->validate($motDePasse, new StrongPassword());

        self::assertCount(0, $violations, \sprintf('Le mot de passe « %s » doit être accepté.', $motDePasse));
    }

    public function testLeMessageDeLongueurMentionLeMinimumDeHuitCaracteres(): void
    {
        $violations = $this->validateur()->validate('court', new StrongPassword());

        $messages = array_map(static fn ($v): string => (string) $v->getMessage(), iterator_to_array($violations));
        self::assertContains('Le mot de passe doit contenir au moins 8 caractères.', $messages);
    }

    public function testLesMessagesIndiquentLeChiffreEtLeCaractereSpecialManquants(): void
    {
        $violations = $this->validateur()->validate('abcdefghij', new StrongPassword());

        $messages = array_map(static fn ($v): string => (string) $v->getMessage(), iterator_to_array($violations));
        self::assertContains('Le mot de passe doit contenir au moins un chiffre.', $messages);
        self::assertContains('Le mot de passe doit contenir au moins un caractère spécial (par exemple ! ? @ # $ % & * - _).', $messages);
    }
}
