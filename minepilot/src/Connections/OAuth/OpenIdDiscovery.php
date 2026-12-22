<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections\OAuth;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use MinePilot\Ai\Providers\ProviderHttp;

/**
 * Reads OpenAI's OpenID discovery document to find the JWKS (to verify ID tokens) and the
 * revocation endpoint. Only used when connecting and disconnecting, so nothing is cached.
 */
final class OpenIdDiscovery
{
    /** @return array<string, mixed> the public signing keys (JWKS) */
    public function jwks(): array
    {
        return $this->fetch($this->endpoint('jwks_uri'));
    }

    public function revocationEndpoint(): string
    {
        return $this->endpoint('revocation_endpoint');
    }

    private function endpoint(string $key): string
    {
        $url = $this->fetch(ChatGptEndpoints::DISCOVERY)[$key] ?? null;

        // SECURITY: the discovery document is trusted only for URLs on OpenAI's auth host over https.
        if (! is_string($url) || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_HOST) !== ChatGptEndpoints::AUTH_HOST) {
            throw new OAuthFailure(OAuthFailure::REASON_UNAVAILABLE);
        }

        return $url;
    }

    /** @return array<string, mixed> */
    private function fetch(string $url): array
    {
        try {
            $response = Http::timeout((int) config('minepilot.ai_timeout_seconds', ProviderHttp::DEFAULT_TIMEOUT_SECONDS))->acceptJson()->get($url);
        } catch (ConnectionException) {
            throw new OAuthFailure(OAuthFailure::REASON_UNAVAILABLE);
        }
        if ($response->failed() || ! is_array($response->json())) {
            throw new OAuthFailure(OAuthFailure::REASON_UNAVAILABLE);
        }

        return $response->json();
    }
}
