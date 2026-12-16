<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Tests\Unit\Middleware;

use MonkeysLegion\Http\Message\Response;
use MonkeysLegion\Http\Message\ServerRequest;
use MonkeysLegion\Http\Message\Stream;
use MonkeysLegion\Http\Message\Uri;
use MonkeysLegion\Http\Middleware\SessionCsrfMiddleware;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\RequestHandlerInterface;

final class SessionCsrfMiddlewareTest extends TestCase
{
    public function testOriginIsCheckedBeforeTheSessionToken(): void
    {
        $middleware = new SessionCsrfMiddleware(
            sessionToken: static fn (): never => throw new \LogicException('Session must not be read.'),
            origin: 'https://app.example.test',
        );
        $request = (new ServerRequest(method: 'POST', uri: new Uri('https://app.example.test/form'), body: Stream::empty()))
            ->withHeader('Origin', 'https://other.example.test');
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');

        self::assertSame(419, $middleware->process($request, $handler)->getStatusCode());
    }

    public function testSingleHeaderOrFormTokenIsAcceptedWithoutOrigin(): void
    {
        $middleware = new SessionCsrfMiddleware(sessionToken: static fn (): string => 'session-token');
        $request = new ServerRequest(method: 'POST', uri: new Uri('https://app.example.test/form'), body: Stream::empty());
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(Response::noContent());

        self::assertSame(204, $middleware->process($request->withHeader('X-CSRF-Token', 'session-token'), $handler)->getStatusCode());
        self::assertSame(204, $middleware->process($request->withParsedBody(['_csrf' => 'session-token']), $handler)->getStatusCode());
        self::assertSame(419, $middleware->process($request->withHeader('X-CSRF-Token', ['session-token', 'session-token']), $handler)->getStatusCode());
    }
}
