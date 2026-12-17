<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Security;

use Psr\Http\Message\ServerRequestInterface;

final readonly class ClientIpResolver
{
    public const string ATTRIBUTE = 'client_ip';
    private const int MAX_HEADER_BYTES = 8192;

    private IpAddressSet $trustedProxies;

    /** @param list<string> $trustedProxies */
    public function __construct(
        array $trustedProxies = [],
        private TrustedHeader $trustedHeader = TrustedHeader::None,
    ) {
        $this->trustedProxies = new IpAddressSet($trustedProxies);
    }

    /** Resolve from transport metadata, ignoring existing request attributes. */
    public function resolve(ServerRequestInterface $request): ?string
    {
        $peer = self::peer($request);
        if ($peer === null || $this->trustedHeader === TrustedHeader::None || !$this->trustedProxies->contains($peer)) {
            return $peer;
        }

        $values = $request->getHeader($this->trustedHeader->value);
        if ($values === []) {
            return $peer;
        }

        $chain = \implode(',', $values);
        if (\strlen($chain) > self::MAX_HEADER_BYTES) {
            return null;
        }

        // Inspect only the suffix vouched for by trusted peers. Do not skip an invalid hop.
        $hop = $peer;
        foreach (\array_reverse(\explode(',', $chain)) as $token) {
            $hop = IpAddressSet::normalize(\trim($token, " \t"));
            if ($hop === null || !$this->trustedProxies->contains($hop)) {
                return $hop;
            }
        }
        return $hop;
    }

    /** Read trusted middleware output, or the direct peer when no resolver has run. */
    public static function fromRequest(ServerRequestInterface $request): ?string
    {
        $attributes = $request->getAttributes();
        if (\array_key_exists(self::ATTRIBUTE, $attributes)) {
            return IpAddressSet::normalize($attributes[self::ATTRIBUTE]);
        }
        return self::peer($request);
    }

    private static function peer(ServerRequestInterface $request): ?string
    {
        return IpAddressSet::normalize($request->getServerParams()['REMOTE_ADDR'] ?? null);
    }
}
