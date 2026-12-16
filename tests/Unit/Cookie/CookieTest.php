<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Tests\Unit\Cookie;

use MonkeysLegion\Http\Cookie\Cookie;
use MonkeysLegion\Http\Cookie\CookieJar;
use MonkeysLegion\Http\Cookie\SameSite;
use MonkeysLegion\Http\Message\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CookieTest extends TestCase
{
    public function testSecureDefaults(): void
    {
        self::assertSame('theme=dark; Path=/; Secure; HttpOnly; SameSite=Lax', new Cookie('theme', 'dark')->toHeaderValue());
        self::assertSame(
            '__Host-Http-theme=dark; Path=/; Secure; HttpOnly; SameSite=Strict',
            new Cookie(name: '__Host-Http-theme', value: 'dark', sameSite: SameSite::Strict)->toHeaderValue(),
        );
    }

    public function testDeletionPreservesScopeAndAttributes(): void
    {
        $cookie = new Cookie(
            name: 'theme',
            value: 'dark',
            path: '/account',
            domain: '.EXAMPLE.test',
            httpOnly: false,
            sameSite: SameSite::None,
            expires: 3600,
            maxAge: 60,
        );
        self::assertSame(
            'theme=dark; Path=/account; Domain=example.test; Expires=Thu, 01 Jan 1970 01:00:00 GMT;'
            . ' Max-Age=60; Secure; SameSite=None',
            $cookie->toHeaderValue(),
        );
        self::assertSame(
            'theme=; Path=/account; Domain=example.test; Expires=Thu, 01 Jan 1970 00:00:00 GMT;'
            . ' Max-Age=0; Secure; SameSite=None',
            $cookie->expired()->toHeaderValue(),
        );
    }

    public function testJarIsImmutableAndAppendsSeparateHeaderValues(): void
    {
        $first = new Cookie('theme', 'dark');
        $replacement = new Cookie('theme', 'system');
        $separatePath = new Cookie(name: 'theme', value: 'light', path: '/account');
        $separateDomain = new Cookie(name: 'theme', value: 'light', domain: 'example.test');
        $original = new CookieJar()->withCookie($first);
        $updated = $original->withCookie($replacement)->withCookie($separatePath)->withCookie($separateDomain);
        $response = Response::noContent()->withHeader('Set-Cookie', 'existing=yes');
        self::assertSame(['existing=yes', $first->toHeaderValue()], $original->applyTo($response)->getHeader('Set-Cookie'));
        self::assertSame([
            'existing=yes',
            $replacement->toHeaderValue(),
            $separatePath->toHeaderValue(),
            $separateDomain->toHeaderValue(),
        ], $updated->applyTo($response)->getHeader('Set-Cookie'));
        self::assertSame(['existing=yes'], $response->getHeader('Set-Cookie'));
    }

    /** @param array{name?: string, value?: string, path?: string, domain?: string, secure?: bool,
     * httpOnly?: bool, sameSite?: SameSite, expires?: int, maxAge?: int} $options
     */
    #[DataProvider('invalidOptions')]
    public function testRejectsInvalidOptions(array $options): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Cookie(...($options + ['name' => 'theme', 'value' => 'dark']));
    }

    /** @return iterable<string, array{array<string, string|bool|int|SameSite>}> */
    public static function invalidOptions(): iterable
    {
        yield 'empty name' => [['name' => '']];
        yield 'non-token name' => [['name' => 'two words']];
        yield 'invalid value' => [['value' => "line\nbreak"]];
        yield 'delimiter in value' => [['value' => 'one;two']];
        yield 'relative path' => [['path' => 'account']];
        yield 'ambiguous trailing whitespace' => [['path' => '/account ']];
        yield 'delimiter in path' => [['path' => '/one;two']];
        yield 'invalid domain' => [['domain' => 'example..test']];
        yield 'IP domain' => [['domain' => '192.0.2.10']];
        yield 'invalid expiry' => [['expires' => -1]];
        yield 'invalid age' => [['maxAge' => -1]];
        yield 'insecure None' => [['sameSite' => SameSite::None, 'secure' => false]];
        yield 'insecure prefix' => [['name' => '__sECURE-theme', 'secure' => false]];
        yield 'host prefix with domain' => [['name' => '__Host-theme', 'domain' => 'example.test']];
        yield 'host prefix with non-root path' => [['name' => '__Host-theme', 'path' => '/account']];
        yield 'HTTP prefix without HttpOnly' => [['name' => '__Http-theme', 'httpOnly' => false]];
    }
}
