<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Web;

use Illuminate\Support\Facades\Http;
use MinePilot\Exceptions\WebFetchFailed;
use MinePilot\Tests\TestCase;
use MinePilot\Web\WebSearchService;

final class WebSearchServiceTest extends TestCase
{
    public function test_is_not_configured_without_a_searxng_url(): void
    {
        config()->set('minepilot.searxng_url', null);

        expect((new WebSearchService())->isConfigured())->toBeFalse()
            ->and(fn () => (new WebSearchService())->search('x'))->toThrow(WebFetchFailed::class);
    }

    public function test_queries_the_json_api_and_filters_non_web_links(): void
    {
        config()->set('minepilot.searxng_url', 'http://searx.lan:8080/');
        config()->set('minepilot.web_search_max_results', 2);
        Http::fake(['searx.lan:8080/*' => Http::response(['results' => [
            ['title' => 'Paper docs', 'url' => 'https://docs.papermc.io/', 'content' => 'Docs'],
            ['title' => 'Evil', 'url' => 'javascript:alert(1)', 'content' => 'x'],
            ['title' => '', 'url' => 'https://a.example.com/', 'content' => 'B'],
            ['title' => 'Third', 'url' => 'https://c.example.com/', 'content' => 'C'],
        ]])]);

        $hits = (new WebSearchService())->search('paper config');

        expect($hits)->toHaveCount(2)
            ->and($hits[0]->title)->toBe('Paper docs')
            ->and($hits[1]->title)->toBe('https://a.example.com/');
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'http://searx.lan:8080/search?') && $r['q'] === 'paper config' && $r['format'] === 'json');
    }

    public function test_a_bad_answer_is_an_error(): void
    {
        config()->set('minepilot.searxng_url', 'http://searx.lan:8080');
        Http::fake(['*' => Http::response('nope', 500)]);

        expect(fn () => (new WebSearchService())->search('x'))->toThrow(WebFetchFailed::class);
    }
}
