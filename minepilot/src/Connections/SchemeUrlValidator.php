<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections;

use MinePilot\Connections\Contracts\UrlValidator;
use MinePilot\Exceptions\UnsafeUrl;

/**
 * Interim UrlValidator: checks scheme and literal hosts only (no DNS resolution).
 * Never treat this as full SSRF protection; MC-22 replaces it.
 */
final class SchemeUrlValidator implements UrlValidator
{
    private const ALLOWED_SCHEMES = ['http', 'https'];

    public function assertSafe(string $url, bool $allowPrivate): void
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

        // SECURITY: only http/https, a host, and no embedded credentials.
        if (! in_array($scheme, self::ALLOWED_SCHEMES, true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrl('Base URL must be http(s) with a host and no credentials');
        }

        if (! $allowPrivate && $this->isPrivateLiteral($host)) {
            throw new UnsafeUrl('Private or loopback hosts are not allowed');
        }
    }

    private function isPrivateLiteral(string $host): bool
    {
        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return true;
        }

        return filter_var($host, FILTER_VALIDATE_IP) !== false
            && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
}
