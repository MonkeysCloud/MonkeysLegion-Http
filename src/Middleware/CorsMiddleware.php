<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Middleware;

use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * MonkeysLegion Framework — HTTP Package
 *
 * CORS middleware with full preflight support.
 *
 * Features:
 *  • Wildcard support: '*' anywhere in the allow-list allows every origin
 *  • Subdomain wildcards: 'https://*.example.com' matches any subdomain
 *  • Preflight OPTIONS handling with Access-Control-Max-Age
 *  • Supports credentials, exposed headers, allowed methods
 *  • Origin reflection: echoes requesting origin when it matches the allow-list
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */
final class CorsMiddleware implements MiddlewareInterface
{
    private const string HOST_LABEL = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';

    /**
     * @param list<string>  $allowedOrigins   Allowed origin URLs; '*' (anywhere in the list)
     *                                        allows every origin, and patterns such as
     *                                        'https://*.example.com' match subdomains.
     * @param list<string>  $allowedMethods   HTTP methods to accept.
     * @param list<string>  $allowedHeaders   Request headers to accept.
     * @param list<string>  $exposedHeaders   Response headers the browser may read.
     * @param bool          $allowCredentials Whether to send credentials header.
     * @param int           $maxAge           Preflight cache duration in seconds.
     * @throws InvalidArgumentException If the allow-list combines '*' with credentials
     *                                  or contains an invalid wildcard pattern.
     */
    public function __construct(
        private readonly array $allowedOrigins   = [],
        private readonly array $allowedMethods   = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
        private readonly array $allowedHeaders   = ['Content-Type', 'Authorization', 'X-Requested-With', 'Accept'],
        private readonly array $exposedHeaders   = [],
        private readonly bool  $allowCredentials = false,
        private readonly int   $maxAge           = 86400,
    ) {
        if ($allowCredentials && \in_array('*', $allowedOrigins, true)) {
            throw new InvalidArgumentException('CORS credentials cannot be enabled with an unrestricted wildcard origin.');
        }

        $label = self::HOST_LABEL;
        foreach ($allowedOrigins as $allowed) {
            if ($allowed !== '*' && \str_contains($allowed, '*')
                && !\preg_match('~\Ahttps?://\*\.' . $label . '(?:\.' . $label . ')*(?::[0-9]{1,5})?\z~i', $allowed)
            ) {
                throw new InvalidArgumentException('CORS wildcard patterns must use http(s)://*.host with an optional port.');
            }
        }
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        $origin = $request->getHeaderLine('Origin');

        // With no CORS policy, leave the response unchanged.
        if ($this->allowedOrigins === []) {
            return $handler->handle($request);
        }

        // Cache entries must vary by Origin even when no CORS headers are granted.
        if ($origin === '' || !$this->isOriginAllowed($origin)) {
            return $this->varyByOrigin($handler->handle($request));
        }

        // Preflight request
        if ($request->getMethod() === 'OPTIONS') {
            return $this->preflight($origin);
        }

        // Actual request — add CORS headers to response
        $response = $handler->handle($request);
        return $this->addCorsHeaders($response, $origin);
    }

    // ── Internal ───────────────────────────────────────────────

    private function isOriginAllowed(string $origin): bool
    {
        // Literal '*' anywhere in the list allows every origin.
        if (\in_array('*', $this->allowedOrigins, true)) {
            return true;
        }

        // Exact origin match.
        if (\in_array($origin, $this->allowedOrigins, true)) {
            return true;
        }

        // Pattern match, e.g. 'https://*.example.com'.
        foreach ($this->allowedOrigins as $allowed) {
            if (\str_contains($allowed, '*') && $this->originMatchesPattern($origin, $allowed)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Match an origin against a wildcard pattern (e.g. 'https://*.example.com').
     * The wildcard matches one or more complete DNS labels.
     */
    private function originMatchesPattern(string $origin, string $pattern): bool
    {
        $labels = self::HOST_LABEL . '(?:\.' . self::HOST_LABEL . ')*';
        $regex = '~\A' . \str_replace('\*', $labels, \preg_quote($pattern, '~')) . '\z~i';
        return \preg_match($regex, $origin) === 1;
    }

    private function preflight(string $origin): ResponseInterface
    {
        $response = new \MonkeysLegion\Http\Message\Response(
            \MonkeysLegion\Http\Message\Stream::empty(),
            204,
        );

        $response = $this->addCorsHeaders($response, $origin);

        return $response
            ->withHeader('Access-Control-Allow-Methods', \implode(', ', $this->allowedMethods))
            ->withHeader('Access-Control-Allow-Headers', \implode(', ', $this->allowedHeaders))
            ->withHeader('Access-Control-Max-Age', (string) $this->maxAge);
    }

    private function addCorsHeaders(ResponseInterface $response, string $origin): ResponseInterface
    {
        $originValue = \in_array('*', $this->allowedOrigins, true) ? '*' : $origin;
        $response = $this->varyByOrigin($response->withHeader('Access-Control-Allow-Origin', $originValue));

        if ($this->allowCredentials) {
            $response = $response->withHeader('Access-Control-Allow-Credentials', 'true');
        }

        if ($this->exposedHeaders !== []) {
            $response = $response->withHeader('Access-Control-Expose-Headers', \implode(', ', $this->exposedHeaders));
        }

        return $response;
    }

    private function varyByOrigin(ResponseInterface $response): ResponseInterface
    {
        foreach (\explode(',', $response->getHeaderLine('Vary')) as $field) {
            $field = \strtolower(\trim($field));
            if ($field === 'origin' || $field === '*') {
                return $response;
            }
        }

        return $response->withAddedHeader('Vary', 'Origin');
    }
}
