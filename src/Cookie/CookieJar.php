<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Cookie;

use Psr\Http\Message\ResponseInterface;

/** An immutable collection of outbound cookies, scoped to a single response. */
final class CookieJar
{
    /** @var array<string, Cookie> */
    private array $cookies = [];

    public function withCookie(Cookie $cookie): self
    {
        $jar = clone $this;
        // None of these fields can contain NUL, so scope keys cannot collide.
        $jar->cookies[$cookie->name . "\0" . $cookie->domain . "\0" . $cookie->path] = $cookie;
        return $jar;
    }

    public function applyTo(ResponseInterface $response): ResponseInterface
    {
        foreach ($this->cookies as $cookie) {
            $response = $response->withAddedHeader('Set-Cookie', $cookie->toHeaderValue());
        }
        return $response;
    }
}
