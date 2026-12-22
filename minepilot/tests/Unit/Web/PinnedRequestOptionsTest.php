<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Web;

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
            ->and($options['stream'])->toBeTrue()
            ->and($options['timeout'])->toBe(7)
            ->and($options['verify'])->toBeTrue()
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
}
