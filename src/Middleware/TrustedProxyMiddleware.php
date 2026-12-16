<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * MonkeysLegion Framework — HTTP Package
 *
 * Resolves the real client IP from trusted proxy headers.
 *
 * Walks X-Forwarded-For from right to left, stopping at the first
 * untrusted hop. Trusted proxies must append their peer's IP address.
 *
 * Sets the `client_ip` request attribute for downstream consumers.
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */
final class TrustedProxyMiddleware implements MiddlewareInterface
{
    /**
     * @param list<string> $trustedProxies Trusted proxy IPs or CIDRs.
     * @param string       $attributeName  Request attribute name for resolved IP.
     */
    public function __construct(
        private readonly array  $trustedProxies = [],
        private readonly string $attributeName  = 'client_ip',
    ) {
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        $remoteAddr = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        $clientIp = is_string($remoteAddr) && filter_var($remoteAddr, FILTER_VALIDATE_IP) !== false
            ? $remoteAddr : '0.0.0.0';
        $forwarded = $request->getHeaderLine('X-Forwarded-For');

        if ($clientIp !== '0.0.0.0' && $forwarded !== '' && $this->isTrusted($clientIp)) {
            foreach (array_reverse(explode(',', $forwarded)) as $hop) {
                $hop = trim($hop);
                if (filter_var($hop, FILTER_VALIDATE_IP) === false) {
                    break;
                }
                $clientIp = $hop;
                if (!$this->isTrusted($hop)) {
                    break;
                }
            }
        }

        $request = $request->withAttribute($this->attributeName, $clientIp);

        return $handler->handle($request);
    }

    // ── Internal ───────────────────────────────────────────────

    private function isTrusted(string $ip): bool
    {
        foreach ($this->trustedProxies as $trusted) {
            if (\str_contains($trusted, '/')) {
                if ($this->ipInCidr($ip, $trusted)) {
                    return true;
                }
            } elseif ($ip === $trusted) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if an IP falls within a CIDR block.
     */
    private function ipInCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = \explode('/', $cidr, 2);
        if (!ctype_digit($bits) || strlen($bits) > 3) {
            return false;
        }
        $bits = (int) $bits;

        $ipBin  = @\inet_pton($ip);
        $subBin = @\inet_pton($subnet);

        if ($ipBin === false || $subBin === false || \strlen($ipBin) !== \strlen($subBin)) {
            return false;
        }

        $byteLen  = \strlen($ipBin);
        $totalBits = $byteLen * 8;

        if ($bits < 0 || $bits > $totalBits) {
            return false;
        }

        // Build mask using packed bytes
        $mask = \str_repeat("\xff", \intdiv($bits, 8));
        if ($bits % 8 !== 0) {
            $mask .= \chr(0xff << (8 - ($bits % 8)) & 0xff);
        }
        $mask = \str_pad($mask, $byteLen, "\x00");

        return ($ipBin & $mask) === ($subBin & $mask);
    }
}
