<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Middleware;

use MonkeysLegion\Http\Security\ClientIpResolver;
use MonkeysLegion\Http\Security\TrustedHeader;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Publishes the resolved client IP for downstream consumers. */
final class TrustedProxyMiddleware implements MiddlewareInterface
{
    private readonly ClientIpResolver $resolver;

    /**
     * @param list<string> $trustedProxies Trusted proxy IPs or CIDRs.
     * @param string $attributeName Optional alias for the canonical client_ip attribute.
     */
    public function __construct(
        array $trustedProxies = [],
        private readonly string $attributeName = ClientIpResolver::ATTRIBUTE,
        TrustedHeader $trustedHeader = TrustedHeader::None,
    ) {
        $this->resolver = new ClientIpResolver($trustedProxies, $trustedHeader);
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        $ip = $this->resolver->resolve($request);
        $request = $request->withAttribute(ClientIpResolver::ATTRIBUTE, $ip);
        if ($this->attributeName !== ClientIpResolver::ATTRIBUTE) {
            $request = $request->withAttribute($this->attributeName, $ip);
        }
        return $handler->handle($request);
    }
}
