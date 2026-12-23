<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Support\Net;

use MinePilot\Connections\Contracts\UrlValidator;
use MinePilot\Exceptions\UnsafeUrl;

/**
 * SSRF guard for user supplied base URLs (Ollama now, web fetch in MC-22): http(s) only, no
 * credentials, a name or a plain dotted/IPv6 literal (decimal, octal, hex and short IPv4 forms are
 * refused), a port from config('minepilot.ollama_allowed_ports'), and the host is resolved HERE:
 * every resolved address must be public unless the admin allows private targets.
 *
 * Call it again right before each use, not only when the URL is saved. Redirects must be turned off
 * by the caller, and the caller must connect to the returned address (PinnedRequestOptions), otherwise
 * the HTTP client resolves the name again (DNS rebinding). A host ending in "." is refused: the pin
 * would not apply to it.
 */
final class ResolvingUrlValidator implements UrlValidator
{
    private const SCHEMES = ['http' => 80, 'https' => 443];

    /** Decimal or 0x-hex labels only: "2130706433", "0x7f.1", "0177.0.0.1", "127.1". */
    private const NUMERIC_HOST = '/^(?:0x[0-9a-f]*|\d+)(?:\.(?:0x[0-9a-f]*|\d+))*$/i';

    private const HOST_NAME = '/^[a-z0-9](?:[a-z0-9._-]*[a-z0-9])?$/';

    private readonly HostResolver $resolver;

    public function __construct(?HostResolver $resolver = null)
    {
        $this->resolver = $resolver ?? new DnsHostResolver();
    }

    public function assertSafe(string $url, bool $allowPrivate): VettedUrl
    {
        // A base URL gets a path appended, which a query or fragment would swallow.
        if (strpbrk($url, '?#') !== false) {
            throw new UnsafeUrl('A base URL must not have a query or fragment');
        }
        [$scheme, $host, $port] = $this->parse($url);

        if (! $allowPrivate && ! in_array($port, array_map('intval', (array) config('minepilot.ollama_allowed_ports')), true)) {
            throw new UnsafeUrl('Port is not allowed');
        }

        $addresses = $this->addresses($host);
        if ($addresses === []) {
            throw new UnsafeUrl('Host does not resolve');
        }
        foreach ($addresses as $address) {
            if (! $allowPrivate && ! IpRanges::isPublic($address)) {
                throw new UnsafeUrl('Private, loopback or reserved addresses are not allowed');
            }
        }

        return new VettedUrl($scheme, $host, $port, $addresses[0]);
    }

    /**
     * Resolves and vets a URL for a fetch (MC-22): scheme, host form, an allowed port and EVERY
     * resolved address must be public. Returns the address the caller must connect to (pin it with
     * CURLOPT_RESOLVE) so a second DNS answer cannot change the target.
     *
     * @param  list<int>  $allowedPorts
     */
    public function vet(string $url, array $allowedPorts): VettedUrl
    {
        [$scheme, $host, $port] = $this->parse($url);

        if (! in_array($port, $allowedPorts, true)) {
            throw new UnsafeUrl('Port is not allowed');
        }
        $addresses = $this->addresses($host);
        if ($addresses === []) {
            throw new UnsafeUrl('Host does not resolve');
        }
        foreach ($addresses as $address) {
            if (! IpRanges::isPublic($address)) {
                throw new UnsafeUrl('Private, loopback or reserved addresses are not allowed');
            }
        }

        return new VettedUrl($scheme, $host, $port, $addresses[0]);
    }

    /** @return array{0: string, 1: string, 2: int} scheme, host and port */
    private function parse(string $url): array
    {
        $parts = preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1 ? false : parse_url($url);
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        $host = is_array($parts) ? strtolower(trim((string) ($parts['host'] ?? ''), '[]')) : '';

        if (! isset(self::SCHEMES[$scheme]) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrl('URL must be http(s) with a host and no credentials');
        }
        $this->assertHostForm($host);

        return [$scheme, $host, (int) ($parts['port'] ?? self::SCHEMES[$scheme])];
    }

    private function assertHostForm(string $host): void
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return; // a clean dotted IPv4 or an IPv6 literal; its range is checked later
        }
        if (str_contains($host, ':') || preg_match(self::NUMERIC_HOST, $host) === 1 || preg_match(self::HOST_NAME, $host) !== 1) {
            throw new UnsafeUrl('Host form is not allowed');
        }
    }

    /** @return list<string> */
    private function addresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }
        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return ['127.0.0.1'];
        }

        return $this->resolver->resolve($host);
    }
}
