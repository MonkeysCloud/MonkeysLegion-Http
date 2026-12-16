<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Middleware;

use MonkeysLegion\Http\Message\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Verifies a synchronizer token supplied by the application's active session. */
final readonly class SessionCsrfMiddleware implements MiddlewareInterface
{
    /**
     * @param \Closure(ServerRequestInterface): (?string) $sessionToken
     * @param list<string> $except Exact paths or subtree prefixes ending in `/`.
     */
    public function __construct(
        private \Closure $sessionToken,
        private ?string $origin = null,
        private array $except = [],
        private string $field = '_csrf',
        private string $header = 'X-CSRF-Token',
    ) {
        if ($field === '' || \preg_match('/\A[!#$%&\'*+.^_`|~0-9A-Za-z-]+\z/', $header) !== 1) {
            throw new \InvalidArgumentException('Invalid CSRF field or header name.');
        }
        foreach ($except as $path) {
            if (!\is_string($path) || $path === '/' || !\str_starts_with($path, '/')
                || \preg_match('~[?#%\\\\\s]|//|/(?:\.|\.\.)(?:/|$)~', $path) === 1
            ) {
                throw new \InvalidArgumentException('CSRF exceptions must be explicit, non-root URL paths.');
            }
        }
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        foreach ($this->except as $exception) {
            if ($path === $exception || (\str_ends_with($exception, '/') && \str_starts_with($path, $exception)
                && \preg_match('~[?#%\\\\\s]|//|/(?:\.|\.\.)(?:/|$)~', $path) === 0)) {
                return $handler->handle($request);
            }
        }

        if (!\in_array(\strtoupper($request->getMethod()), ['GET', 'HEAD', 'OPTIONS'], true)) {
            if (!$this->allowsSource($request) || !$this->tokensMatch($request)) {
                return Response::json([
                    'type' => 'about:blank',
                    'title' => 'CSRF token validation failed',
                    'status' => 419,
                ], status: 419)->withHeader('Content-Type', 'application/problem+json')
                    ->withHeader('Cache-Control', 'private, no-store');
            }
        }

        return $handler->handle($request)->withHeader('Cache-Control', 'private, no-store');
    }

    private function allowsSource(ServerRequestInterface $request): bool
    {
        if (\strtolower(\trim($request->getHeaderLine('Sec-Fetch-Site'))) === 'cross-site') {
            return false;
        }

        if (!$request->hasHeader('Origin')) {
            return true;
        }

        $origins = $request->getHeader('Origin');
        return $this->origin !== null && $origins === [$this->origin];
    }

    private function tokensMatch(ServerRequestInterface $request): bool
    {
        $expected = ($this->sessionToken)($request);
        if ($expected === null || $expected === '') {
            return false;
        }

        foreach (\array_unique([$this->header, 'X-XSRF-TOKEN']) as $header) {
            if ($request->hasHeader($header)) {
                $values = $request->getHeader($header);
                return \count($values) === 1 && \hash_equals($expected, $values[0]);
            }
        }

        $body = $request->getParsedBody();
        $token = \is_array($body) ? ($body[$this->field] ?? null) : null;
        return \is_string($token) && \hash_equals($expected, $token);
    }
}
