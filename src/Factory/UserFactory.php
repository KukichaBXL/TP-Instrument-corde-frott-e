<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    /** Mot de passe de démo commun à tous les comptes créés par défaut. */
    public const string MOT_DE_PASSE_DEMO = 'demo1234';

    /** @var array<string, string> Hash mis en cache par mot de passe (le hachage est volontairement lent). */
    private static array $hashes = [];

    public function __construct(private readonly UserPasswordHasherInterface $passwordHasher)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return User::class;
    }

    /**
     * Compte administrateur connu : admin@exemple.test.
     */
    public function admin(): static
    {
        return $this->with(['email' => 'admin@exemple.test', 'roles' => ['ROLE_ADMIN']]);
    }

    /**
     * Définit le mot de passe en clair ; seul le hash est stocké.
     */
    public function withMotDePasse(string $motDePasse): static
    {
        return $this->with(['password' => $this->hasher($motDePasse)]);
    }

    protected function defaults(): array
    {
        return [
            'email' => self::faker()->unique()->safeEmail(),
            'roles' => [],
            'password' => $this->hasher(self::MOT_DE_PASSE_DEMO),
        ];
    }

    private function hasher(string $motDePasse): string
    {
        return self::$hashes[$motDePasse] ??= $this->passwordHasher->hashPassword(new User(), $motDePasse);
    }
}
