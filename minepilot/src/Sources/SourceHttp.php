<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use MinePilot\Exceptions\WebFetchFailed;

/**
 * The one place the content sources call their (fixed, trusted-host) JSON APIs.
 * Sends an identifying User-Agent (Modrinth requires one), never follows redirects,
 * and turns every failure into null after logging the URL and status (never headers, so API keys stay out).
 */
final class SourceHttp
{
    public const USER_AGENT = 'MinePilot/0.1 (Pelican Panel plugin)';

    private const TIMEOUT_SECONDS = 10;

    private const ACCEPT_HEADER = 'Accept';

    private const ACCEPT_JSON = 'application/json';

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, string>  $headers
     * @return array<mixed>|null decoded JSON, or null when the source does not know the address
     *
     * @throws WebFetchFailed when the source did not answer properly
     */
    public function getJson(string $url, array $query = [], array $headers = []): ?array
    {
        try {
            $response = Http::withUserAgent((string) config('minepilot.web_user_agent', self::USER_AGENT))
                ->withHeaders($headers + [self::ACCEPT_HEADER => self::ACCEPT_JSON])
                ->timeout(self::TIMEOUT_SECONDS)
                ->withoutRedirecting()
                ->get($url, $query);
        } catch (ConnectionException $e) {
            Log::channel((string) config('minepilot.log_channel'))->warning('MinePilot content source unreachable', ['host' => (string) parse_url($url, PHP_URL_HOST), 'exception' => $e::class]);

            throw new WebFetchFailed('source_failed');
        }

        if (! $response->successful()) {
            Log::channel((string) config('minepilot.log_channel'))->warning('MinePilot content source error', ['host' => (string) parse_url($url, PHP_URL_HOST), 'status' => $response->status()]);

            // Unknown project or malformed id; anything else (outage, rate limit) must not look like "no results".
            return in_array($response->status(), [400, 404], true) ? null : throw new WebFetchFailed('source_failed');
        }

        $json = $response->json();

        return is_array($json) ? $json : null;
    }
}
