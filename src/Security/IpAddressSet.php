<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Security;

/** Compiled set of literal IPv4/IPv6 addresses and CIDRs. */
final readonly class IpAddressSet
{
    private const string MAPPED_PREFIX = "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff";

    /** @var list<array{network: string, mask: string}> */
    private array $networks;

    /** @param list<string> $entries */
    public function __construct(array $entries)
    {
        $networks = [];
        foreach ($entries as $entry) {
            [$address, $prefix] = \array_pad(\explode('/', $entry, 2), 2, null);
            $packed = self::pack($address);
            if ($packed === null) {
                throw new \InvalidArgumentException('Invalid IP address in address set.');
            }

            $bits = \strlen($packed) * 8;
            if ($prefix !== null) {
                if (\preg_match('/\A[0-9]{1,3}\z/', $prefix) !== 1 || (int) $prefix > $bits) {
                    throw new \InvalidArgumentException('Invalid CIDR prefix in address set.');
                }
                $bits = (int) $prefix;
            }

            if (\str_starts_with($packed, self::MAPPED_PREFIX)) {
                if ($bits < 96) {
                    throw new \InvalidArgumentException('IPv4-mapped IPv6 networks require a prefix of at least 96.');
                }
                $packed = \substr($packed, 12);
                $bits -= 96;
            }

            $mask = \str_repeat("\xff", \intdiv($bits, 8));
            if ($bits % 8 !== 0) {
                $mask .= \chr(0xff << (8 - $bits % 8) & 0xff);
            }
            $mask = \str_pad(string: $mask, length: \strlen($packed), pad_string: "\x00");
            $networks[] = ['network' => $packed & $mask, 'mask' => $mask];
        }
        $this->networks = $networks;
    }

    public static function normalize(mixed $address): ?string
    {
        $packed = self::pack($address);
        if ($packed === null) {
            return null;
        }
        $canonical = \inet_ntop(self::unmap($packed));
        return $canonical === false ? null : $canonical;
    }

    public function contains(string $address): bool
    {
        $packed = self::pack($address);
        if ($packed === null) {
            return false;
        }
        $packed = self::unmap($packed);
        foreach ($this->networks as ['network' => $network, 'mask' => $mask]) {
            if (\strlen($packed) === \strlen($mask) && ($packed & $mask) === $network) {
                return true;
            }
        }
        return false;
    }

    private static function pack(mixed $address): ?string
    {
        if (!\is_string($address) || \filter_var($address, \FILTER_VALIDATE_IP) === false) {
            return null;
        }
        $packed = \inet_pton($address);
        return $packed === false ? null : $packed;
    }

    private static function unmap(string $packed): string
    {
        return \str_starts_with($packed, self::MAPPED_PREFIX) ? \substr($packed, 12) : $packed;
    }
}
