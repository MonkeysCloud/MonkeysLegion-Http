<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Tests\Unit\Middleware;

use MonkeysLegion\Http\Message\Response;
use MonkeysLegion\Http\Message\ServerRequest;
use MonkeysLegion\Http\Message\Stream;
use MonkeysLegion\Http\Message\Uri;
use MonkeysLegion\Http\Middleware\TrustedProxyMiddleware;
use MonkeysLegion\Http\Security\TrustedHeader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class IpCaptureHandler implements RequestHandlerInterface
{
    public ?string $resolvedIp = null;

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $ip = $request->getAttribute('client_ip');
        $this->resolvedIp = \is_string($ip) ? $ip : null;
        return Response::json(['ok' => true]);
    }
}

final class TrustedProxyMiddlewareTest extends TestCase
{
    /**
     * @param array<string, string> $headers
     */
    private function request(string $remoteAddr, array $headers = []): ServerRequest
    {
        return new ServerRequest(
            'GET',
            new Uri('http://localhost/'),
            Stream::empty(),
            $headers,
            '1.1',
            ['REMOTE_ADDR' => $remoteAddr],
        );
    }

    /**
     * @param list<string> $trusted
     */
    private function resolve(ServerRequest $request, array $trusted = ['127.0.0.1']): ?string
    {
        $handler = new IpCaptureHandler();
        new TrustedProxyMiddleware(trustedProxies: $trusted, trustedHeader: TrustedHeader::XForwardedFor)
            ->process($request, $handler);
        return $handler->resolvedIp;
    }

    #[Test]
    public function resolves_x_forwarded_for_through_trusted_proxies(): void
    {
        $request = $this->request('127.0.0.1', ['X-Forwarded-For' => '203.0.113.50, 10.0.0.1']);
        $this->assertSame('203.0.113.50', $this->resolve($request, ['127.0.0.1', '10.0.0.0/8']));
        $this->assertSame('10.0.0.1', $this->resolve($request));
    }

    #[Test]
    public function resolves_ipv6_from_x_forwarded_for(): void
    {
        $request = $this->request('127.0.0.1', ['X-Forwarded-For' => '2001:db8::1']);
        $this->assertSame('2001:db8::1', $this->resolve($request));
    }

    #[Test]
    public function ignores_other_forwarding_headers(): void
    {
        $request = $this->request('127.0.0.1', [
            'CF-Connecting-IP' => '192.0.2.1',
            'X-Real-IP' => '192.0.2.2',
            'Forwarded' => 'for=192.0.2.3',
        ]);
        $this->assertSame('127.0.0.1', $this->resolve($request));
    }

    #[Test]
    public function ignores_headers_from_untrusted_proxies(): void
    {
        $request = $this->request('10.0.0.5', ['X-Forwarded-For' => '203.0.113.50']);
        $this->assertSame('10.0.0.5', $this->resolve($request));
    }

    #[Test]
    public function marks_invalid_forwarded_ip_unknown(): void
    {
        $request = $this->request('127.0.0.1', ['X-Forwarded-For' => 'not-an-ip']);
        $this->assertNull($this->resolve($request));
    }

    #[Test]
    public function trusted_proxies_support_cidr_ranges(): void
    {
        $request = $this->request('10.1.2.3', ['X-Forwarded-For' => '203.0.113.50']);
        $this->assertSame('203.0.113.50', $this->resolve($request, ['10.0.0.0/8']));
    }
}
