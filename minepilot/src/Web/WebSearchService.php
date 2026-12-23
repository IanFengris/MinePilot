<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Web;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use MinePilot\Exceptions\WebFetchFailed;

/**
 * Web search through the SearXNG JSON API (GET {searxng_url}/search?q=…&format=json).
 *
 * SECURITY: the SearXNG address is set by the panel ADMIN (config/env), not by a user or the AI, and
 * usually lives on the local network, so it is called directly (without redirects) instead of through
 * SafeHttp, which would refuse private addresses. The AI can only choose the query text. Result titles,
 * snippets and URLs come from the internet and are untrusted. Without a configured URL the tool tells
 * the AI to use the provider's native search.
 */
final class WebSearchService
{
    public function isConfigured(): bool
    {
        return trim((string) config('minepilot.searxng_url')) !== '';
    }

    /**
     * @return list<SearchHit>
     *
     * @throws WebFetchFailed when SearXNG is not configured, unreachable or answers badly
     */
    public function search(string $query): array
    {
        if (! $this->isConfigured()) {
            throw new WebFetchFailed('search_unconfigured', 'SearXNG is not configured');
        }

        try {
            $response = Http::withoutRedirecting()
                ->withUserAgent((string) config('minepilot.web_user_agent'))
                ->timeout((int) config('minepilot.web_search_timeout_seconds'))
                ->acceptJson()
                ->get(rtrim((string) config('minepilot.searxng_url'), '/').'/search', ['q' => $query, 'format' => 'json']);
        } catch (ConnectionException) {
            throw new WebFetchFailed('search_failed', 'SearXNG unreachable');
        }
        $results = $response->successful() ? $response->json('results') : null;
        if (! is_array($results)) {
            throw new WebFetchFailed('search_failed', 'SearXNG answered with status '.$response->status());
        }

        return $this->toHits($results);
    }

    /**
     * @param  array<mixed>  $results
     * @return list<SearchHit>
     */
    private function toHits(array $results): array
    {
        $hits = [];
        $snippetMax = (int) config('minepilot.web_search_snippet_chars');
        foreach ($results as $result) {
            $url = is_array($result) ? (string) ($result['url'] ?? '') : '';
            // Only web links reach the AI and the UI (no javascript:, data:, file:).
            if (preg_match('#^https?://#i', $url) !== 1) {
                continue;
            }
            $title = trim((string) ($result['title'] ?? ''));
            $hits[] = new SearchHit(
                $title !== '' ? $title : $url,
                $url,
                mb_substr(trim((string) ($result['content'] ?? '')), 0, $snippetMax),
            );
            if (count($hits) >= (int) config('minepilot.web_search_max_results')) {
                break;
            }
        }

        return $hits;
    }
}
