<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Connections;

use MinePilot\Exceptions\UnsafeUrl;
use MinePilot\Support\Net\IpRanges;
use MinePilot\Support\Net\ResolvingUrlValidator;
use MinePilot\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ResolvingUrlValidatorTest extends TestCase
{
    private function validator(): ResolvingUrlValidator
    {
        return new ResolvingUrlValidator(new ArrayHostResolver([
            'ollama.example.com' => ['93.184.216.34'],
            'two-faced.example.com' => ['93.184.216.34', '10.0.0.5'],
            'internal.example.com' => ['10.0.0.5'],
            'metadata.example.com' => ['169.254.169.254'],
            'v6.example.com' => ['2606:2800:220:1:248:1893:25c8:1946'],
            'mapped.example.com' => ['::ffff:7f00:1'],
        ]));
    }

    /** @return array<string, array{0: string}> */
    public static function blockedUrls(): array
    {
        return [
            'decimal ip' => ['http://2130706433/'],
            'short ip' => ['http://127.1/'],
            'hex ip' => ['http://0x7f.1/'],
            'octal ip' => ['http://0177.0.0.1/'],
            'loopback' => ['http://127.0.0.1:11434'],
            'localhost' => ['http://localhost:11434'],
            'subdomain of localhost' => ['http://a.localhost'],
            'private literal' => ['http://192.168.1.10'],
            'metadata literal' => ['http://169.254.169.254'],
            'cgnat' => ['http://100.64.0.1'],
            'mapped ipv6' => ['http://[::ffff:127.0.0.1]/'],
            'mapped ipv6 hex' => ['http://[::ffff:7f00:1]/'],
            'ipv6 loopback' => ['http://[::1]/'],
            'ipv6 unique local' => ['http://[fd00:ec2::254]/'],
            'host resolving private' => ['http://internal.example.com'],
            'host with one private address' => ['http://two-faced.example.com'],
            'host resolving to metadata' => ['http://metadata.example.com'],
            'host resolving to mapped loopback' => ['http://mapped.example.com'],
            'unresolvable host' => ['http://nope.example.com'],
            'bad scheme' => ['ftp://ollama.example.com'],
            'credentials' => ['http://user:pw@ollama.example.com'],
            'odd port' => ['http://ollama.example.com:6379'],
            'backslash' => ['http://ollama.example.com\\@127.0.0.1'],
            'space' => ['http://ollama.example.com /x'],
            'no host' => ['http:///x'],
            'trailing dot' => ['http://ollama.example.com./'],
            'query' => ['http://ollama.example.com/?a=1'],
            'fragment' => ['http://ollama.example.com/#x'],
        ];
    }

    #[DataProvider('blockedUrls')]
    public function test_blocks_dangerous_urls(string $url): void
    {
        $this->expectException(UnsafeUrl::class);
        $this->validator()->assertSafe($url, false);
    }

    /** @return array<string, array{0: string}> */
    public static function allowedUrls(): array
    {
        return [
            'public host' => ['http://ollama.example.com:11434'],
            'https default port' => ['https://ollama.example.com'],
            'public ipv4 literal' => ['http://93.184.216.34:8080'],
            'public ipv6 host' => ['https://v6.example.com'],
        ];
    }

    #[DataProvider('allowedUrls')]
    public function test_accepts_public_targets(string $url): void
    {
        $this->validator()->assertSafe($url, false);
        $this->addToAssertionCount(1);
    }

    public function test_admin_switch_allows_private_targets_and_any_port_but_not_numeric_forms(): void
    {
        $this->validator()->assertSafe('http://127.0.0.1:12345', true);
        $this->validator()->assertSafe('http://internal.example.com:9000', true);
        $this->addToAssertionCount(2);

        $this->expectException(UnsafeUrl::class);
        $this->validator()->assertSafe('http://2130706433/', true);
    }

    public function test_vet_refuses_a_trailing_dot_but_accepts_a_query(): void
    {
        $this->assertSame('93.184.216.34', $this->validator()->vet('https://ollama.example.com/?a=1', [443])->ip);

        $this->expectException(UnsafeUrl::class);
        $this->validator()->vet('https://ollama.example.com./', [443]);
    }

    public function test_ip_ranges_cover_embedded_ipv4_forms(): void
    {
        foreach (['::ffff:10.0.0.1', '64:ff9b::7f00:1', '2002:7f00:1::', '::7f00:1', '0.0.0.0', '224.0.0.1', 'fe80::1', 'not-an-ip'] as $ip) {
            $this->assertFalse(IpRanges::isPublic($ip), $ip);
        }
        foreach (['8.8.8.8', '93.184.216.34', '2606:4700:4700::1111', '::ffff:8.8.8.8'] as $ip) {
            $this->assertTrue(IpRanges::isPublic($ip), $ip);
        }
    }
}
