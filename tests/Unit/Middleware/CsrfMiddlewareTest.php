<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Tests\Unit\Middleware;

use MonkeysLegion\Http\Message\Response;
use MonkeysLegion\Http\Message\ServerRequest;
use MonkeysLegion\Http\Message\Stream;
use MonkeysLegion\Http\Message\Uri;
use MonkeysLegion\Http\Middleware\CsrfMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class CsrfMiddlewareTest extends TestCase
{
    private const string COOKIE = '__Host-csrf_token';
    private const string BINDING = 'test-browser-session';

    private static function binding(ServerRequestInterface $request): ?string
    {
        $binding = $request->getAttribute('verified_session_binding');
        return \is_string($binding) ? $binding : null;
    }

    private function request(string $method, ?string $binding = self::BINDING): ServerRequestInterface
    {
        return new ServerRequest(method: $method, uri: new Uri('https://app.example/'), body: Stream::empty())
            ->withAttribute('verified_session_binding', $binding);
    }

    private function accepted(string $token): RequestHandlerInterface
    {
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')
            ->with($this->callback(static fn (ServerRequestInterface $request): bool =>
                $request->getAttribute('csrf_token') === $token))
            ->willReturn(Response::noContent()->withHeader('Cache-Control', 'public, max-age=60'));

        return $handler;
    }

    /** @return array{string, string} Token and signed cookie value. */
    private function issue(CsrfMiddleware $middleware, ServerRequestInterface $request): array
    {
        $token = '';
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->willReturnCallback(
            static function (ServerRequestInterface $request) use (&$token): Response {
                $attribute = $request->getAttribute('csrf_token');
                self::assertIsString($attribute);
                $token = $attribute;
                return Response::noContent()->withHeader('Set-Cookie', 'preference=dark; Path=/');
            },
        );
        $response = $middleware->process($request, $handler);
        self::assertSame(204, $response->getStatusCode());
        self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        $cookies = $response->getHeader('Set-Cookie');
        self::assertCount(2, $cookies);
        self::assertSame('preference=dark; Path=/', $cookies[0]);
        $cookie = $cookies[1];
        self::assertMatchesRegularExpression('/\A' . self::COOKIE . '=[a-f0-9]{64}\.[a-f0-9]{64}; Path=\/; Secure; HttpOnly; SameSite=Strict\z/', $cookie);
        [, $value] = \explode('=', \explode(';', $cookie, 2)[0], 2);
        self::assertStringStartsWith($token . '.', $value);

        return [$token, $value];
    }

    public function testIssuesAndReusesCookieOnSafeRequests(): void
    {
        $middleware = new CsrfMiddleware(\random_bytes(32), self::binding(...));
        [$token, $cookie] = $this->issue($middleware, $this->request('GET'));

        foreach (['HEAD', 'OPTIONS'] as $method) {
            $response = $middleware->process(
                $this->request($method)->withCookieParams([self::COOKIE => $cookie]),
                $this->accepted($token),
            );
            self::assertSame(204, $response->getStatusCode());
            self::assertFalse($response->hasHeader('Set-Cookie'));
            self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        }
    }

    public function testRefreshesInvalidCookieOnSafeRequest(): void
    {
        $middleware = new CsrfMiddleware(\random_bytes(32), self::binding(...));
        $this->issue($middleware, $this->request('GET')->withCookieParams([self::COOKIE => ['invalid']]));
    }

    public function testAcceptsHeaderAndFormTokensAcrossWorkers(): void
    {
        $key = \random_bytes(32);
        [$token, $cookie] = $this->issue(new CsrfMiddleware($key, self::binding(...)), $this->request('GET'));
        $middleware = new CsrfMiddleware($key, self::binding(...));
        $cookies = [self::COOKIE => $cookie];

        $form = $this->request('POST')->withCookieParams($cookies)->withParsedBody(['_csrf' => $token]);
        $header = $this->request('PATCH')->withCookieParams($cookies)->withHeader('X-CSRF-Token', $token);
        foreach ([$form, $header] as $request) {
            $response = $middleware->process($request, $this->accepted($token));
            self::assertSame(204, $response->getStatusCode());
            self::assertFalse($response->hasHeader('Set-Cookie'));
        }
    }

    /** @return iterable<string, array{string}> */
    public static function invalidSubmissions(): iterable
    {
        foreach (['missing', 'query only', 'mismatched', 'non-string form', 'multiple headers', 'empty header',
            'missing cookie', 'legacy cookie', 'invalid signature', 'changed binding', 'changed key'] as $case) {
            yield $case => [$case];
        }
    }

    #[DataProvider('invalidSubmissions')]
    public function testRejectsInvalidSubmission(string $case): void
    {
        $middleware = new CsrfMiddleware(\random_bytes(32), self::binding(...));
        [$token, $cookie] = $this->issue($middleware, $this->request('GET'));
        $request = $this->request('DELETE')->withCookieParams([self::COOKIE => $cookie]);
        $validForm = $request->withParsedBody(['_csrf' => $token]);
        $request = match ($case) {
            'missing' => $request,
            'changed key' => $validForm,
            'query only' => $request->withQueryParams(['_csrf' => $token]),
            'mismatched' => $request->withParsedBody(['_csrf' => \str_repeat($token[0] === 'a' ? 'b' : 'a', 64)]),
            'non-string form' => $request->withParsedBody(['_csrf' => [$token]]),
            'multiple headers' => $validForm->withHeader('X-CSRF-Token', [$token, $token]),
            'empty header' => $validForm->withHeader('X-CSRF-Token', ''),
            'missing cookie' => $validForm->withCookieParams([]),
            'legacy cookie' => $validForm->withCookieParams([self::COOKIE => $token]),
            'invalid signature' => $validForm->withCookieParams([
                self::COOKIE => \substr($cookie, 0, -1) . (\str_ends_with($cookie, 'a') ? 'b' : 'a'),
            ]),
            'changed binding' => $validForm->withAttribute('verified_session_binding', 'rotated-browser-session'),
            default => throw new \LogicException('Unknown test case.'),
        };
        if ($case === 'changed key') {
            $middleware = new CsrfMiddleware(\random_bytes(32), self::binding(...));
        }

        $this->assertRejected($middleware, $request);
    }

    public function testRejectsRequestsWithoutBinding(): void
    {
        $middleware = new CsrfMiddleware(\random_bytes(32), self::binding(...));
        $this->assertRejected($middleware, $this->request('GET', null));
        $this->assertRejected($middleware, $this->request('POST', ''));
    }

    public function testRejectsShortSigningKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new CsrfMiddleware(\random_bytes(31), self::binding(...));
    }

    public function testSupportsExplicitLocalHttpConfiguration(): void
    {
        $middleware = new CsrfMiddleware(
            signingKey: \random_bytes(32),
            resolveBinding: self::binding(...),
            fieldName: 'request_token',
            headerName: 'X-Request-Token',
            tokenLength: 16,
            secureCookie: false,
        );
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(Response::noContent());
        $response = $middleware->process($this->request('GET'), $handler);
        $cookie = $response->getHeaderLine('Set-Cookie');
        if (\preg_match('/\Acsrf_token=(([a-f0-9]{32})\.[a-f0-9]{64}); Path=\/; HttpOnly; SameSite=Strict\z/', $cookie, $parts) !== 1) {
            self::fail('Expected a signed cookie for local HTTP development.');
        }
        [, $value, $token] = $parts;
        $request = $this->request('POST')->withCookieParams(['csrf_token' => $value]);
        self::assertSame(204, $middleware->process(
            $request->withParsedBody(['request_token' => $token]),
            $this->accepted($token),
        )->getStatusCode());
        self::assertSame(204, $middleware->process(
            $request->withHeader('X-Request-Token', $token),
            $this->accepted($token),
        )->getStatusCode());
    }

    private function assertRejected(CsrfMiddleware $middleware, ServerRequestInterface $request): void
    {
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');
        $response = $middleware->process($request, $handler);
        self::assertSame(403, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertFalse($response->hasHeader('Set-Cookie'));
    }
}
