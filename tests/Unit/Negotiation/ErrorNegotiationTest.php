<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Tests\Unit\Negotiation;

use MonkeysLegion\Http\Negotiation\ErrorNegotiation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ErrorNegotiationTest extends TestCase
{
    #[DataProvider('acceptHeaders')]
    public function testNegotiatesProblemDetails(string $accept, bool $expected): void
    {
        self::assertSame($expected, ErrorNegotiation::prefersProblemJson($accept));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function acceptHeaders(): iterable
    {
        yield 'no preference' => ['', false];
        yield 'wildcard only' => ['*/*', false];
        yield 'application wildcard only' => ['application/*', false];
        yield 'legacy JSON alias' => ['application/json', true];
        yield 'problem media type, uppercase' => ['APPLICATION/PROBLEM+JSON', true];
        yield 'unrelated media type' => ['application/json-seq', false];
        yield 'explicit rejection' => ['application/json;q=0, */*', false];
        yield 'real media type takes precedence over alias' => ['application/json,application/problem+json;q=0', false];
        yield 'HTML preferred' => ['application/json;Q=0.5, text/html', false];
        yield 'JSON preferred' => ['text/html;q=0.2, application/json', true];
        yield 'explicit HTML wins ties' => ['application/json, text/html', false];
        yield 'explicit JSON wins wildcard tie' => ['*/*,application/json', true];
        yield 'HTML wildcard has greater weight' => ['text/*,application/json;q=0.5', false];
        yield 'specific rejection overrides wildcard' => ['text/html;q=0,text/*,application/json;q=0.5', true];
        yield 'malformed quality' => ['application/json;q=1.5', false];
        yield 'not a quality parameter' => ['application/json;foo="part;q=0,more"', true];
    }
}
