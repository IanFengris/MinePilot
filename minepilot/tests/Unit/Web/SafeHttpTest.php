<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Web;

use Illuminate\Support\Facades\Http;
use MinePilot\Exceptions\UnsafeUrl;
use MinePilot\Exceptions\WebFetchFailed;
use MinePilot\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class SafeHttpTest extends TestCase
{
    private const MAX = 1000;

    private const TIMEOUT = 5;

    /** @return array<string, array{0: string}> */
    public static function blockedUrls(): array
    {
        return [
            '0.0.0.0' => ['http://0.0.0.0/'],
            '10/8' => ['http://10.1.2.3/'],
            '100.64/10 carrier NAT' => ['http://100.64.0.1/'],
            '127/8' => ['http://127.0.0.1/'],
            '169.254/16 metadata' => ['http://169.254.169.254/latest/meta-data/'],
            '172.16/12' => ['http://172.16.5.5/'],
            '192.168/16' => ['http://192.168.0.1/'],
            '::1' => ['http://[::1]/'],
            'fc00::/7' => ['http://[fc00::1]/'],
            'fe80::/10' => ['http://[fe80::1]/'],
            'ipv4-mapped ipv6 loopback' => ['http://[::ffff:127.0.0.1]/'],
            'decimal ip' => ['http://2130706433/'],
            'localhost' => ['http://localhost/'],
            'name resolving to 10/8' => ['http://internal.example.com/'],
            'name resolving to metadata' => ['http://metadata.example.com/'],
            'name with one private address among public ones' => ['http://mixed.example.com/'],
            'name resolving to fe80::' => ['https://rebind6.example.com/'],
            'name resolving to mapped ipv6' => ['https://mapped.example.com/'],
            'unknown name' => ['http://nope.invalid/'],
        ];
    }

    #[DataProvider('blockedUrls')]
    public function test_blocks_private_loopback_link_local_and_metadata_addresses(string $url): void
    {
        Http::fake();

        expect(fn () => WebFactory::safeHttp()->get($url, self::MAX, self::TIMEOUT))->toThrow(UnsafeUrl::class);
        Http::assertNothingSent();
    }

    /** @return array<string, array{0: string}> */
    public static function blockedPortsAndSchemes(): array
    {
        return [
            'port 8080' => ['http://example.com:8080/'],
            'ssh port' => ['https://example.com:22/'],
            'port 81' => ['http://example.com:81/'],
            'ftp' => ['ftp://example.com/'],
            'file' => ['file:///etc/passwd'],
            'gopher' => ['gopher://example.com/'],
            'credentials in url' => ['http://user:pass@example.com/'],
            'javascript' => ['javascript:alert(1)'],
        ];
    }

    #[DataProvider('blockedPortsAndSchemes')]
    public function test_allows_only_http_and_https_on_ports_80_and_443(string $url): void
    {
        Http::fake();

        expect(fn () => WebFactory::safeHttp()->get($url, self::MAX, self::TIMEOUT))->toThrow(UnsafeUrl::class);
        Http::assertNothingSent();
    }

    public function test_fetches_a_public_page(): void
    {
        Http::fake(['https://example.com/*' => Http::response('hello', 200, ['Content-Type' => 'text/plain'])]);

        $response = WebFactory::safeHttp()->get('https://example.com/a', self::MAX, self::TIMEOUT);

        expect($response->status)->toBe(200)
            ->and($response->body)->toBe('hello')
            ->and($response->header('Content-Type'))->toBe('text/plain')
            ->and($response->finalUrl)->toBe('https://example.com/a');
    }

    public function test_redirect_to_a_private_ip_is_blocked(): void
    {
        Http::fake(['example.com/*' => Http::response('', 302, ['Location' => 'http://10.0.0.5/admin'])]);

        expect(fn () => WebFactory::safeHttp()->get('https://example.com/a', self::MAX, self::TIMEOUT))->toThrow(UnsafeUrl::class);
        Http::assertSentCount(1);
    }

    public function test_redirect_to_a_name_resolving_to_the_metadata_address_is_blocked(): void
    {
        Http::fake(['example.com/*' => Http::response('', 301, ['Location' => 'http://metadata.example.com/'])]);

        expect(fn () => WebFactory::safeHttp()->get('https://example.com/', self::MAX, self::TIMEOUT))->toThrow(UnsafeUrl::class);
        Http::assertSentCount(1);
    }

    public function test_redirect_to_a_blocked_port_or_scheme_is_blocked(): void
    {
        Http::fake(['example.com/*' => Http::sequence()
            ->push('', 302, ['Location' => 'http://other.example.org:8080/'])
            ->push('', 302, ['Location' => 'file:///etc/passwd'])]);

        expect(fn () => WebFactory::safeHttp()->get('https://example.com/', self::MAX, self::TIMEOUT))->toThrow(UnsafeUrl::class)
            ->and(fn () => WebFactory::safeHttp()->get('https://example.com/', self::MAX, self::TIMEOUT))->toThrow(UnsafeUrl::class);
    }

    public function test_follows_relative_and_absolute_redirects_up_to_three(): void
    {
        Http::fake([
            'example.com/start' => Http::response('', 302, ['Location' => '/second']),
            'example.com/second' => Http::response('', 301, ['Location' => 'third']),
            'example.com/third' => Http::response('', 307, ['Location' => 'https://other.example.org/final']),
            'other.example.org/final' => Http::response('done', 200),
        ]);

        $response = WebFactory::safeHttp()->get('https://example.com/start', self::MAX, self::TIMEOUT);

        expect($response->body)->toBe('done')->and($response->finalUrl)->toBe('https://other.example.org/final');
        Http::assertSentCount(4);
    }

    public function test_a_fourth_redirect_is_refused(): void
    {
        Http::fake(['example.com/*' => Http::response('', 302, ['Location' => '/again'])]);

        expect(fn () => WebFactory::safeHttp()->get('https://example.com/', self::MAX, self::TIMEOUT))->toThrow(UnsafeUrl::class);
        Http::assertSentCount(4);
    }

    public function test_redirect_without_location_fails(): void
    {
        Http::fake(['example.com/*' => Http::response('', 302)]);

        expect(fn () => WebFactory::safeHttp()->get('https://example.com/', self::MAX, self::TIMEOUT))->toThrow(WebFetchFailed::class);
    }

    public function test_size_limit_stops_a_body_that_is_too_large(): void
    {
        Http::fake(['example.com/*' => Http::response(str_repeat('a', 5000), 200)]);

        expect(fn () => WebFactory::safeHttp()->get('https://example.com/', 100, self::TIMEOUT))->toThrow(WebFetchFailed::class);
    }

    public function test_size_limit_uses_the_declared_content_length(): void
    {
        Http::fake(['example.com/*' => Http::response('small', 200, ['Content-Length' => '99999999'])]);

        expect(fn () => WebFactory::safeHttp()->get('https://example.com/', 100, self::TIMEOUT))->toThrow(WebFetchFailed::class);
    }

    public function test_body_exactly_at_the_limit_is_accepted(): void
    {
        Http::fake(['example.com/*' => Http::response(str_repeat('a', 100), 200)]);

        expect(WebFactory::safeHttp()->get('https://example.com/', 100, self::TIMEOUT)->body)->toHaveLength(100);
    }

    public function test_head_returns_status_and_lower_case_headers_with_the_same_rules(): void
    {
        Http::fake(['example.com/*' => Http::response('', 200, ['Content-Length' => '42', 'Content-Disposition' => 'attachment; filename="a.jar"'])]);

        $result = WebFactory::safeHttp()->head('https://example.com/a.jar');

        expect($result['status'])->toBe(200)
            ->and($result['headers']['content-length'])->toBe('42')
            ->and($result['headers']['content-disposition'])->toContain('a.jar');
        Http::assertSent(fn ($request) => $request->method() === 'HEAD');
        expect(fn () => WebFactory::safeHttp()->head('http://127.0.0.1/'))->toThrow(UnsafeUrl::class);
    }
}
