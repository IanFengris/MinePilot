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

final class PageFetcherTest extends TestCase
{
    public function test_fetches_html_and_returns_text_with_final_url(): void
    {
        Http::fake(['example.com/*' => Http::response('<html><head><title>T</title></head><body><h1>Hi</h1></body></html>', 200, ['Content-Type' => 'text/html; charset=utf-8'])]);

        $page = WebFactory::pageFetcher()->fetch('https://example.com/p');

        expect($page->title)->toBe('T')->and($page->text)->toContain('# Hi')->and($page->url)->toBe('https://example.com/p');
    }

    public function test_converts_other_charsets_to_utf8(): void
    {
        $latin1 = mb_convert_encoding('<body><p>Café</p></body>', 'ISO-8859-1', 'UTF-8');
        Http::fake(['example.com/*' => Http::response($latin1, 200, ['Content-Type' => 'text/html; charset=ISO-8859-1'])]);

        expect(WebFactory::pageFetcher()->fetch('https://example.com/')->text)->toContain('Café');
    }

    public function test_plain_text_is_returned_as_is(): void
    {
        Http::fake(['example.com/*' => Http::response('line <b>one</b>', 200, ['Content-Type' => 'text/plain'])]);

        expect(WebFactory::pageFetcher()->fetch('https://example.com/')->text)->toBe('line <b>one</b>');
    }

    public function test_refuses_binary_content_and_error_statuses(): void
    {
        Http::fake(['example.com/bin' => Http::response('MZ', 200, ['Content-Type' => 'application/octet-stream']), 'example.com/missing' => Http::response('no', 404)]);

        expect(fn () => WebFactory::pageFetcher()->fetch('https://example.com/bin'))->toThrow(WebFetchFailed::class)
            ->and(fn () => WebFactory::pageFetcher()->fetch('https://example.com/missing'))->toThrow(WebFetchFailed::class);
    }

    public function test_refuses_an_answer_that_is_compressed_anyway(): void
    {
        Http::fake(['example.com/*' => Http::response('x', 200, ['Content-Type' => 'text/plain', 'Content-Encoding' => 'br'])]);

        expect(fn () => WebFactory::pageFetcher()->fetch('https://example.com/'))->toThrow(WebFetchFailed::class);
    }

    public function test_blocked_urls_never_reach_the_network(): void
    {
        Http::fake();

        expect(fn () => WebFactory::pageFetcher()->fetch('http://169.254.169.254/'))->toThrow(UnsafeUrl::class);
        Http::assertNothingSent();
    }
}
