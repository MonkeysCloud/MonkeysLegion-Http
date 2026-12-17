<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Tests\Unit\Middleware;

use MonkeysLegion\Http\Message\Response;
use MonkeysLegion\Http\Middleware\DeprecationMiddleware;
use MonkeysLegion\Router\Attributes\Deprecated;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class DeprecationMiddlewareTest extends TestCase
{
    public function testAddsDeprecationHeadersFromRouteHandler(): void
    {
        $response = $this->dispatch([$this, 'datedEndpoint']);

        self::assertSame('@1700000000', $response->getHeaderLine('Deprecation'));
        self::assertSame('Wed, 11 Nov 2026 23:59:59 GMT', $response->getHeaderLine('Sunset'));
        self::assertSame('<https://example.com/migrate>; rel="deprecation"', $response->getHeaderLine('Link'));
    }

    public function testUndatedDeprecationOmitsOptionalHeaders(): void
    {
        $response = $this->dispatch([self::class, 'undatedEndpoint']);

        self::assertSame('true', $response->getHeaderLine('Deprecation'));
        self::assertFalse($response->hasHeader('Sunset'));
        self::assertFalse($response->hasHeader('Link'));
    }

    public function testSkipsInvalidAndUnannotatedHandlers(): void
    {
        foreach ([null, [false, 42], [self::class, 'missingEndpoint'], [self::class, __FUNCTION__]] as $target) {
            self::assertFalse($this->dispatch($target)->hasHeader('Deprecation'));
        }
    }

    #[Deprecated(since: '@1700000000', sunset: 'Wed, 11 Nov 2026 23:59:59 GMT', link: 'https://example.com/migrate')]
    public function datedEndpoint(): void
    {
    }

    #[Deprecated]
    public function undatedEndpoint(): void
    {
    }

    private function dispatch(mixed $target): \Psr\Http\Message\ResponseInterface
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getAttribute')->willReturn($target);
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(Response::noContent());

        return new DeprecationMiddleware()->process($request, $handler);
    }
}
