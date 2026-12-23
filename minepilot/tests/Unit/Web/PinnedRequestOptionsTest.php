<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Web;

use GuzzleHttp\Psr7\Request;
use GuzzleHttp\TransferStats;
use MinePilot\Exceptions\UnsafeUrl;
use MinePilot\Exceptions\WebFetchFailed;
use MinePilot\Support\Net\VettedUrl;
use MinePilot\Tests\TestCase;
use MinePilot\Web\PinnedRequestOptions;

final class PinnedRequestOptionsTest extends TestCase
{
    public function test_pins_the_vetted_ipv4_address_with_curlopt_resolve(): void
    {
        $options = (new PinnedRequestOptions())->build(new VettedUrl('https', 'example.com', 443, '93.184.216.34'), 7);

        expect($options['curl'][CURLOPT_RESOLVE])->toBe(['example.com:443:93.184.216.34'])
            ->and($options['allow_redirects'])->toBeFalse()
            ->and($options)->not->toHaveKey('stream')
            ->and($options['timeout'])->toBe(7)
            ->and($options['verify'])->toBeTrue()
            ->and($options['decode_content'])->toBeFalse()
            ->and($options['curl'][CURLOPT_PROXY])->toBe('')
            ->and($options['curl'][CURLOPT_PROTOCOLS])->toBe(CURLPROTO_HTTP | CURLPROTO_HTTPS);
    }

    public function test_pins_ipv6_addresses_in_brackets_and_uses_the_real_port(): void
    {
        $options = (new PinnedRequestOptions())->build(new VettedUrl('http', 'v6.example.com', 80, '2606:2800:220:1::1'), 5);

        expect($options['curl'][CURLOPT_RESOLVE])->toBe(['v6.example.com:80:[2606:2800:220:1::1]']);
    }

    public function test_an_ip_literal_host_needs_no_pin(): void
    {
        $options = (new PinnedRequestOptions())->build(new VettedUrl('https', '93.184.216.34', 443, '93.184.216.34'), 5);

        expect($options['curl'])->not->toHaveKey(CURLOPT_RESOLVE);
    }

    public function test_on_stats_aborts_when_curl_connected_to_another_address(): void
    {
        $options = (new PinnedRequestOptions())->build(new VettedUrl('https', 'example.com', 443, '93.184.216.34'), 5);
        $stats = static fn (string $ip): TransferStats => new TransferStats(new Request('GET', 'https://example.com'), null, null, null, ['primary_ip' => $ip]);

        $options['on_stats']($stats('93.184.216.34'));
        expect(fn () => $options['on_stats']($stats('10.0.0.5')))->toThrow(UnsafeUrl::class);
    }

    public function test_progress_callback_aborts_oversized_bodies(): void
    {
        $options = (new PinnedRequestOptions())->build(new VettedUrl('https', 'example.com', 443, '93.184.216.34'), 5, 100);

        $options['progress'](0, 50);
        expect(fn () => $options['progress'](500, 10))->toThrow(WebFetchFailed::class)
            ->and(fn () => $options['progress'](0, 101))->toThrow(WebFetchFailed::class);
    }

    public function test_head_requests_have_no_body_cap(): void
    {
        $options = (new PinnedRequestOptions())->build(new VettedUrl('https', 'example.com', 443, '93.184.216.34'), 5);

        expect($options)->not->toHaveKey('progress');
    }
}
