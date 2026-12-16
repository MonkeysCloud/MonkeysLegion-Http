<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Middleware;

use MonkeysLegion\Http\Cookie\Cookie;
use MonkeysLegion\Http\Cookie\CookieJar;
use MonkeysLegion\Http\Cookie\SameSite;
use MonkeysLegion\Http\Message\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Signed double-submit CSRF protection; no server-side storage of CSRF tokens. */
final class CsrfMiddleware implements MiddlewareInterface
{
    private readonly string $cookieName;

    /**
     * @param string $signingKey Dedicated secret of at least 32 random bytes.
     * @param \Closure(ServerRequestInterface): (?string) $resolveBinding Resolves a trusted per-session binding.
     * @param int $tokenLength Random token length in bytes before hex encoding.
     */
    public function __construct(
        #[\SensitiveParameter]
        private readonly string $signingKey,
        private readonly \Closure $resolveBinding,
        ?string $cookieName = null,
        private readonly string $fieldName = '_csrf',
        private readonly string $headerName = 'X-CSRF-Token',
        private readonly int $tokenLength = 32,
        private readonly bool $secureCookie = true,
    ) {
        if (\strlen($this->signingKey) < 32) {
            throw new \InvalidArgumentException('The CSRF signing key must be at least 32 bytes.');
        }
        if ($this->tokenLength < 16 || $this->tokenLength > 64) {
            throw new \InvalidArgumentException('CSRF token length must be between 16 and 64 bytes.');
        }
        if ($this->fieldName === '' || \preg_match('/\A[!#$%&\'*+.^_`|~0-9A-Za-z-]+\z/', $this->headerName) !== 1) {
            throw new \InvalidArgumentException('Invalid CSRF field or header name.');
        }

        $this->cookieName = $cookieName ?? ($this->secureCookie ? '__Host-csrf_token' : 'csrf_token');
        $this->cookie(''); // Validate the outbound cookie configuration up front.
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        $binding = ($this->resolveBinding)($request);
        if (!\is_string($binding) || $binding === '') {
            return $this->reject();
        }

        $token = $this->verifyCookie($request, $binding);
        if (\in_array(\strtoupper($request->getMethod()), ['GET', 'HEAD', 'OPTIONS'], true)) {
            if ($token !== null) {
                return $this->handle($request, $handler, $token);
            }

            $token = \bin2hex(\random_bytes($this->tokenLength));
            $cookie = $this->cookie($token . '.' . $this->sign($token, $binding));

            return new CookieJar()->withCookie($cookie)->applyTo($this->handle($request, $handler, $token));
        }

        $submitted = $this->getTokenFromRequest($request);
        if ($token === null || $submitted === null || !\hash_equals($token, $submitted)) {
            return $this->reject();
        }

        return $this->handle($request, $handler, $token);
    }

    private function verifyCookie(ServerRequestInterface $request, string $binding): ?string
    {
        $value = $request->getCookieParams()[$this->cookieName] ?? null;
        $tokenSize = 2 * $this->tokenLength;
        if (!\is_string($value) || \strlen($value) !== $tokenSize + 1 + 64 || $value[$tokenSize] !== '.') {
            return null;
        }

        $token = \substr($value, 0, $tokenSize);
        $signature = \substr($value, $tokenSize + 1);
        if (!$this->isToken($token) || !\hash_equals($this->sign($token, $binding), $signature)) {
            return null;
        }

        return $token;
    }

    private function sign(string $token, string $binding): string
    {
        // These first fields cannot contain NUL. The binding is the final field and may contain any bytes.
        return \hash_hmac('sha256', "csrf:v1\0" . $this->cookieName . "\0" . $token . "\0" . $binding, $this->signingKey);
    }

    private function getTokenFromRequest(ServerRequestInterface $request): ?string
    {
        if ($request->hasHeader($this->headerName)) {
            $headers = $request->getHeader($this->headerName);
            $token = \count($headers) === 1 ? $headers[0] : null;
        } else {
            $body = $request->getParsedBody();
            $token = \is_array($body) ? ($body[$this->fieldName] ?? null) : null;
        }

        return \is_string($token) && $this->isToken($token) ? $token : null;
    }

    private function isToken(string $token): bool
    {
        return \strlen($token) === 2 * $this->tokenLength && \preg_match('/\A[0-9a-f]+\z/', $token) === 1;
    }

    private function handle(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
        string $token,
    ): ResponseInterface {
        // Even without Set-Cookie, the handler may render the token in its response.
        return $handler->handle($request->withAttribute('csrf_token', $token))
            ->withHeader('Cache-Control', 'private, no-store');
    }

    private function cookie(string $value): Cookie
    {
        return new Cookie(
            name: $this->cookieName,
            value: $value,
            secure: $this->secureCookie,
            sameSite: SameSite::Strict,
        );
    }

    private function reject(): ResponseInterface
    {
        return Response::json([
            'status' => 'error',
            'message' => 'CSRF token validation failed.',
        ], status: 403)->withHeader('Cache-Control', 'private, no-store');
    }
}
