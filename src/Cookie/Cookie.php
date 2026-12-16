<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Cookie;

/** Immutable outbound Set-Cookie value. Values must already be valid cookie octets. */
final readonly class Cookie
{
    public ?string $domain;

    public function __construct(
        public string $name,
        public string $value,
        public string $path = '/',
        ?string $domain = null,
        public bool $secure = true,
        public bool $httpOnly = true,
        public SameSite $sameSite = SameSite::Lax,
        public ?int $expires = null,
        public ?int $maxAge = null,
    ) {
        if (\preg_match('/\A[!#$%&\'*+.^_`|~0-9A-Za-z-]+\z/', $name) !== 1) {
            throw new \InvalidArgumentException('Invalid cookie name.');
        }
        if (\preg_match('/\A[\x21\x23-\x2b\x2d-\x3a\x3c-\x5b\x5d-\x7e]*\z/', $value) !== 1) {
            throw new \InvalidArgumentException('Invalid cookie value.');
        }
        if (\preg_match('/\A\/[\x20-\x3a\x3c-\x7e]*\z/', $path) !== 1 || \str_ends_with($path, ' ')) {
            throw new \InvalidArgumentException('Invalid cookie path.');
        }
        $this->domain = $domain === null ? null : self::normalizeDomain($domain);
        if (($expires !== null && ($expires < 0 || $expires > 253402300799)) || ($maxAge !== null && $maxAge < 0)) {
            throw new \InvalidArgumentException('Invalid cookie lifetime.');
        }

        $lowerName = \strtolower($name);
        $hostPrefix = \str_starts_with($lowerName, '__host-');
        $httpPrefix = \str_starts_with($lowerName, '__http-') || \str_starts_with($lowerName, '__host-http-');
        if (!$secure && ($sameSite === SameSite::None || $hostPrefix || $httpPrefix
                || \str_starts_with($lowerName, '__secure-'))) {
            throw new \InvalidArgumentException('This cookie requires Secure.');
        }
        if ($hostPrefix && ($path !== '/' || $this->domain !== null)) {
            throw new \InvalidArgumentException('__Host- cookies require Path=/ and no Domain.');
        }
        if ($httpPrefix && !$httpOnly) {
            throw new \InvalidArgumentException('This cookie prefix requires HttpOnly.');
        }
    }

    public function toHeaderValue(): string
    {
        $parts = [$this->name . '=' . $this->value, 'Path=' . $this->path];
        if ($this->domain !== null) {
            $parts[] = 'Domain=' . $this->domain;
        }
        if ($this->expires !== null) {
            $parts[] = 'Expires=' . \gmdate('D, d M Y H:i:s', $this->expires) . ' GMT';
        }
        if ($this->maxAge !== null) {
            $parts[] = 'Max-Age=' . $this->maxAge;
        }
        if ($this->secure) {
            $parts[] = 'Secure';
        }
        if ($this->httpOnly) {
            $parts[] = 'HttpOnly';
        }
        $parts[] = 'SameSite=' . $this->sameSite->value;
        return \implode('; ', $parts);
    }

    /** Emit a deletion cookie with the same scope and security flags. */
    public function expired(): self
    {
        return new self(
            name: $this->name,
            value: '',
            path: $this->path,
            domain: $this->domain,
            secure: $this->secure,
            httpOnly: $this->httpOnly,
            sameSite: $this->sameSite,
            expires: 0,
            maxAge: 0,
        );
    }

    private static function normalizeDomain(string $domain): string
    {
        if (\str_starts_with($domain, '.')) {
            $domain = \substr($domain, 1);
        }
        $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';
        if (\strlen($domain) > 253 || \filter_var($domain, \FILTER_VALIDATE_IP) !== false
            || \preg_match('/\A' . $label . '(?:\.' . $label . ')*\z/i', $domain) !== 1) {
            throw new \InvalidArgumentException('Invalid cookie domain.');
        }
        return \strtolower($domain);
    }
}
