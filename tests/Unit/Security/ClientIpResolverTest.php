<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Tests\Unit\Security;

use MonkeysLegion\Http\Message\Response;
use MonkeysLegion\Http\Message\ServerRequest;
use MonkeysLegion\Http\Message\Stream;
use MonkeysLegion\Http\Message\Uri;
use MonkeysLegion\Http\Middleware\IpFilterMiddleware;
use MonkeysLegion\Http\Middleware\RateLimitMiddleware;
use MonkeysLegion\Http\Middleware\TrustedProxyMiddleware;
use MonkeysLegion\Http\Security\ClientIpResolver;
use MonkeysLegion\Http\Security\IpAddressSet;
use MonkeysLegion\Http\Security\TrustedHeader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\RequestHandlerInterface;

final class ClientIpResolverTest extends TestCase
{
    public function testForwardingRequiresExplicitMode(): void
    {
        $request = self::request('192.0.2.10')->withHeader('X-Forwarded-For', '198.51.100.20');
        self::assertSame('192.0.2.10', new ClientIpResolver(['192.0.2.10'])->resolve($request));
    }

    public function testAcceptsMultipleHeaderLinesAndCanonicalizesHops(): void
    {
        $resolver = new ClientIpResolver(['192.0.2.10', '2001:db8:1::/64'], TrustedHeader::XForwardedFor);
        $request = self::request('::ffff:192.0.2.10')->withHeader('X-Forwarded-For', [
            ' 2001:0DB8:2:0::A ',
            '2001:0DB8:1::3',
        ]);
        self::assertSame('2001:db8:2::a', $resolver->resolve($request));
    }

    public function testAllTrustedChainUsesLeftmostHop(): void
    {
        $resolver = new ClientIpResolver(['192.0.2.0/24'], TrustedHeader::XForwardedFor);
        $request = self::request('192.0.2.10')->withHeader('X-Forwarded-For', '192.0.2.20, 192.0.2.30');
        self::assertSame('192.0.2.20', $resolver->resolve($request));
    }

    public function testAddressSetsRespectFamilyAndPrefixBoundaries(): void
    {
        $ipv4 = new IpAddressSet(['192.0.2.10/32', '198.51.100.128/25']);
        self::assertTrue($ipv4->contains('192.0.2.10'));
        self::assertFalse($ipv4->contains('192.0.2.11'));
        self::assertTrue($ipv4->contains('198.51.100.255'));
        self::assertFalse($ipv4->contains('198.51.100.127'));

        $mapped = new IpAddressSet(['::ffff:0.0.0.0/96']);
        self::assertTrue($mapped->contains('198.51.100.20'));
        self::assertFalse($mapped->contains('2001:db8::1'));
        self::assertFalse($mapped->contains('unknown'));
    }

    public function testInvalidAndOversizedSelectedChainsAreUnknown(): void
    {
        $resolver = new ClientIpResolver(['192.0.2.10', '192.0.2.11'], TrustedHeader::XForwardedFor);
        $request = self::request('192.0.2.10');
        self::assertNull($resolver->resolve($request->withHeader('X-Forwarded-For', 'unknown, 192.0.2.11')));
        self::assertNull($resolver->resolve($request->withHeader(
            'X-Forwarded-For',
            \str_repeat('192.0.2.11,', 820) . '198.51.100.20',
        )));
        self::assertNull($resolver->resolve(self::request(['192.0.2.10'])));
    }

    public function testMiddlewarePublishesCanonicalAttributeAndAlias(): void
    {
        $proxy = new TrustedProxyMiddleware(
            trustedProxies: ['192.0.2.10'],
            attributeName: 'client_address',
            trustedHeader: TrustedHeader::XForwardedFor,
        );
        $request = self::request('192.0.2.10')->withHeader('X-Forwarded-For', '::ffff:198.51.100.20');
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->with($this->callback(
            static fn (ServerRequest $resolved): bool => $resolved->getAttribute('client_address') === '198.51.100.20'
                && $resolved->getAttribute('client_ip') === '198.51.100.20'
                && $resolved->ip() === '198.51.100.20',
        ))->willReturn(Response::noContent());
        $proxy->process($request, $handler);
        self::assertSame('192.0.2.10', $request->ip());
    }

    public function testFilterDeniesUnknownAndAppliesDenyRulesFirst(): void
    {
        $filter = new IpFilterMiddleware(allowList: ['198.51.100.0/24'], denyList: ['::ffff:198.51.100.128/121']);
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(Response::noContent());
        $request = self::request('198.51.100.20');
        self::assertSame(204, $filter->process($request, $handler)->getStatusCode());
        self::assertSame(403, $filter->process(self::request('198.51.100.128'), $handler)->getStatusCode());
        self::assertSame(403, $filter->process($request->withAttribute('client_ip', null), $handler)->getStatusCode());
        self::assertSame(403, new IpFilterMiddleware(denyList: ['192.0.2.10'])
            ->process(self::request(null), $handler)->getStatusCode());
    }

    public function testLimiterSharesCanonicalAndUnknownBuckets(): void
    {
        $limiter = new RateLimitMiddleware(limit: 1);
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(Response::noContent());
        self::assertSame(204, $limiter->process(self::request('198.51.100.20'), $handler)->getStatusCode());
        self::assertSame(429, $limiter->process(self::request('::ffff:198.51.100.20'), $handler)->getStatusCode());
        self::assertSame(204, $limiter->process(self::request(null), $handler)->getStatusCode());
        self::assertSame(429, $limiter->process(self::request('unknown'), $handler)->getStatusCode());
    }

    #[DataProvider('invalidRules')]
    public function testInvalidRulesFailDuringConstruction(string $rule): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new IpAddressSet([$rule]);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidRules(): iterable
    {
        yield 'non-IP' => ['proxy.local'];
        yield 'nonnumeric prefix' => ['192.0.2.1/invalid'];
        yield 'empty prefix' => ['192.0.2.1/'];
        yield 'out of range' => ['2001:db8::/129'];
        yield 'ambiguous mapped prefix' => ['::ffff:192.0.2.1/95'];
    }

    private static function request(mixed $peer): ServerRequest
    {
        return new ServerRequest(method: 'GET', uri: new Uri('/'), body: Stream::empty(), serverParams: [
            'REMOTE_ADDR' => $peer,
        ]);
    }
}
