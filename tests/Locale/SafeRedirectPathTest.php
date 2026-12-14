<?php

declare(strict_types=1);

namespace App\Tests\Locale;

use App\Locale\SafeRedirectPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SafeRedirectPathTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, ?string}>
     */
    public static function cas(): iterable
    {
        yield 'chemin simple' => ['/catalogue', '/catalogue'];
        yield 'avec requête' => ['/catalogue?page=2&category=cello', '/catalogue?page=2&category=cello'];
        yield 'racine' => ['/', '/'];
        yield 'protocole relatif' => ['//evil.test', null];
        yield 'antislash' => ['/\\evil.test', null];
        yield 'url absolue' => ['https://evil.test', null];
        yield 'javascript' => ['javascript:alert(1)', null];
        yield 'retour chariot' => ["/\r\nSet-Cookie: a=b", null];
        yield 'tabulation' => ["/\t/evil.test", null];
        yield 'vide' => ['', null];
        yield 'nul' => [null, null];
        yield 'tableau' => [['/'], null];
    }

    #[DataProvider('cas')]
    public function testLaValidationDuChemin(mixed $entree, ?string $attendu): void
    {
        self::assertSame($attendu, SafeRedirectPath::sanitize($entree));
    }
}
