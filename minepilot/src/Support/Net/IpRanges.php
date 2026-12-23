<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Support\Net;

/**
 * Decides whether an IP address is a public, routable target (plan section 9.10). Everything that
 * is private, loopback, link-local, carrier-grade NAT, multicast, reserved or a cloud metadata
 * address is "not public". IPv6 forms that embed an IPv4 address (mapped, compatible, NAT64, 6to4)
 * are judged by the embedded IPv4 address too.
 */
final class IpRanges
{
    /** @var list<string> */
    private const BLOCKED_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15',
        '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
    ];

    /** @var list<string> */
    private const BLOCKED_V6 = [
        '::/128', '::1/128', '64:ff9b:1::/48', '100::/64', '2001::/32', '2001:db8::/32',
        'fc00::/7', 'fe80::/10', 'ff00::/8',
    ];

    private const MAPPED_PREFIX_HEX = '00000000000000000000ffff';
    private const NAT64_PREFIX_HEX = '0064ff9b0000000000000000';
    private const SIX_TO_FOUR_PREFIX_HEX = '2002';
    private const V6_BYTES = 16;
    private const V4_BYTES = 4;

    private function __construct()
    {
    }

    /** False for anything that is not a valid IP address. */
    public static function isPublic(string $ip): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }
        if (strlen($packed) === self::V4_BYTES) {
            return ! self::inAny($packed, self::BLOCKED_V4);
        }

        $embedded = self::embeddedV4($packed);
        if ($embedded !== null && self::inAny($embedded, self::BLOCKED_V4)) {
            return false;
        }

        return ! self::inAny($packed, self::BLOCKED_V6);
    }

    /** The IPv4 address hidden inside an IPv6 one, or null. */
    private static function embeddedV4(string $packed): ?string
    {
        $head = bin2hex(substr($packed, 0, 12));

        return match (true) {
            $head === self::MAPPED_PREFIX_HEX, $head === self::NAT64_PREFIX_HEX, $head === str_repeat('0', 24) => substr($packed, 12),
            str_starts_with($head, self::SIX_TO_FOUR_PREFIX_HEX) => substr($packed, 2, self::V4_BYTES),
            default => null,
        };
    }

    /** @param list<string> $cidrs */
    private static function inAny(string $packed, array $cidrs): bool
    {
        foreach ($cidrs as $cidr) {
            if (self::inCidr($packed, $cidr)) {
                return true;
            }
        }

        return false;
    }

    private static function inCidr(string $packed, string $cidr): bool
    {
        [$network, $bits] = explode('/', $cidr);
        $networkBin = (string) inet_pton($network);
        if (strlen($networkBin) !== strlen($packed)) {
            return false;
        }

        $bytes = intdiv((int) $bits, 8);
        $rest = (int) $bits % 8;
        if ($bytes > 0 && substr($packed, 0, $bytes) !== substr($networkBin, 0, $bytes)) {
            return false;
        }
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($packed[$bytes]) & $mask) === (ord($networkBin[$bytes]) & $mask);
    }
}
