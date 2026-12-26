<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Tests\Unit;

use MonkeysLegion\Http\Factory\HttpFactory;
use MonkeysLegion\Http\Message\Response;
use MonkeysLegion\Http\Middleware\AuthMiddleware;
use MonkeysLegion\Http\Middleware\ErrorHandlerMiddleware;
use MonkeysLegion\Http\Middleware\RequestIdMiddleware;
use MonkeysLegion\Http\MiddlewareDispatcher;
use MonkeysLegion\Testing\WorkerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\NullLogger;

final class MiddlewareDispatcherIsolationTest extends WorkerTestCase
{
    #[Test]
    #[DataProvider('warmupRequests')]
    public function reused_dispatcher_handles_the_probe_like_a_cold_dispatcher(
        string $path,
        ?string $token,
        int $expectedWarmupStatus,
    ): void {
        $boot = self::bootDispatcher(...);
        $first = static fn (): ServerRequestInterface => self::request(path: $path, id: 'first', token: $token);
        $second = static fn (): ServerRequestInterface => self::request(path: '/probe', id: 'probe', token: 'bob');

        // The harness compares probe responses only. Check that the fixture also
        // reaches the intended warm-up outcome on an independent dispatcher.
        $warmup = $boot()->handle($first());
        self::assertSame($expectedWarmupStatus, $warmup->getStatusCode());
        if ($expectedWarmupStatus === 401) {
            self::assertSame('Bearer realm="Protected"', $warmup->getHeaderLine('WWW-Authenticate'));
            self::assertSame('first', $warmup->getHeaderLine('X-Request-Id'));
        } elseif ($expectedWarmupStatus === 500) {
            self::assertSame('application/problem+json', $warmup->getHeaderLine('Content-Type'));
            self::assertStringNotContainsString('fixture failure', (string) $warmup->getBody());
        }

        $this->assertRequestIsolation(
            boot: $boot,
            first: $first,
            second: $second,
            observe: static function (ResponseInterface $response): array {
                self::assertSame(200, $response->getStatusCode());
                self::assertSame('probe', $response->getHeaderLine('X-Request-Id'));
                self::assertSame([
                    'path' => '/probe',
                    'uid' => 'bob',
                    'request_id' => 'probe',
                ], \json_decode((string) $response->getBody(), associative: true, flags: \JSON_THROW_ON_ERROR));

                return [
                    'status' => $response->getStatusCode(),
                    'headers' => $response->getHeaders(),
                    'body' => (string) $response->getBody(),
                ];
            },
        );
    }

    /** @return iterable<string, array{string, ?string, int}> */
    public static function warmupRequests(): iterable
    {
        yield 'different authenticated request' => ['/first', 'alice', 200];
        yield 'auth short circuit' => ['/first', null, 401];
        yield 'downstream exception recovered by the outer middleware' => ['/throws', 'alice', 500];
    }

    private static function bootDispatcher(): MiddlewareDispatcher
    {
        return new MiddlewareDispatcher(
            middlewareStack: [
                new ErrorHandlerMiddleware(logger: new NullLogger()),
                new RequestIdMiddleware(),
                new AuthMiddleware(jwtDecoder: static fn (string $token): array|false => match ($token) {
                    'alice', 'bob' => ['sub' => $token],
                    default => false,
                }),
            ],
            finalHandler: new class () implements RequestHandlerInterface {
                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    $path = $request->getUri()->getPath();
                    if ($path === '/throws') {
                        throw new \RuntimeException('fixture failure');
                    }

                    return Response::json([
                        'path' => $path,
                        'uid' => $request->getAttribute('uid'),
                        'request_id' => $request->getAttribute('request_id'),
                    ]);
                }
            },
        );
    }

    private static function request(string $path, string $id, ?string $token): ServerRequestInterface
    {
        $request = new HttpFactory()->createServerRequest('GET', 'http://example.test' . $path)
            ->withHeader('Accept', 'application/json')
            ->withHeader('X-Request-Id', $id);

        return $token === null ? $request : $request->withHeader('Authorization', 'Bearer ' . $token);
    }
}
