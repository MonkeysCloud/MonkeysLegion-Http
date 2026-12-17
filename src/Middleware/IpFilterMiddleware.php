<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Middleware;

use MonkeysLegion\Http\Message\Response;
use MonkeysLegion\Http\Security\ClientIpResolver;
use MonkeysLegion\Http\Security\IpAddressSet;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** IP-based access control with allow/deny lists and CIDR support. */
final class IpFilterMiddleware implements MiddlewareInterface
{
    private readonly IpAddressSet $allowed;
    private readonly IpAddressSet $denied;
    private readonly bool $hasAllowList;
    private readonly bool $hasRules;

    /**
     * @param list<string> $allowList Allowed IPs/CIDRs (empty = no allow list).
     * @param list<string> $denyList Denied IPs/CIDRs (checked first).
     */
    public function __construct(
        array $allowList = [],
        array $denyList = [],
        private readonly int $denyStatus = 403,
    ) {
        $this->allowed = new IpAddressSet($allowList);
        $this->denied = new IpAddressSet($denyList);
        $this->hasAllowList = $allowList !== [];
        $this->hasRules = $this->hasAllowList || $denyList !== [];
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        $ip = ClientIpResolver::fromRequest($request);
        if ($ip === null) {
            return $this->hasRules ? $this->reject() : $handler->handle($request);
        }
        if ($this->denied->contains($ip) || ($this->hasAllowList && !$this->allowed->contains($ip))) {
            return $this->reject();
        }
        return $handler->handle($request);
    }

    private function reject(): ResponseInterface
    {
        return Response::json([
            'status' => 'error',
            'message' => 'Access denied.',
        ], $this->denyStatus);
    }
}
