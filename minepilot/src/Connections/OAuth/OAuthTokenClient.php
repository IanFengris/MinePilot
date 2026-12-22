<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections\OAuth;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use MinePilot\Ai\Providers\ProviderHttp;
use Symfony\Component\HttpFoundation\Response as Status;

/**
 * The only class that POSTs to OpenAI's token and revocation endpoints (form encoded, no client
 * secret). Never logs request or response bodies: they contain codes and tokens.
 */
final class OAuthTokenClient
{
    /** Error codes that mean the refresh token can never work again (OpenAI "Refresh errors"). */
    private const UNUSABLE_REFRESH_CODES = [
        'invalid_grant', 'invalid_refresh_token', 'token_expired', 'refresh_token_expired',
        'refresh_token_invalidated', 'refresh_token_reused',
    ];

    /** @throws OAuthFailure */
    public function exchangeCode(string $clientId, string $code, string $verifier): TokenSet
    {
        $response = $this->post(ChatGptEndpoints::TOKEN, [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'code' => $code,
            'code_verifier' => $verifier,
            'redirect_uri' => ChatGptEndpoints::REDIRECT_URI, // must be identical to the authorize request
            'resource' => ChatGptEndpoints::RESOURCE,
        ], false);

        return TokenSet::fromResponse((array) $response->json());
    }

    /**
     * Uses the issued client id (never the dynamic one). `scope` is omitted so the grant is kept.
     *
     * @throws OAuthFailure REASON_REFRESH_REJECTED when the sign-in must be repeated
     */
    public function refresh(string $clientId, string $refreshToken): TokenSet
    {
        $response = $this->post(ChatGptEndpoints::TOKEN, [
            'grant_type' => 'refresh_token',
            'client_id' => $clientId,
            'refresh_token' => $refreshToken,
            'resource' => ChatGptEndpoints::RESOURCE,
        ], true);

        return TokenSet::fromResponse((array) $response->json());
    }

    /** An empty 200 is success, also when the token was already invalid. */
    public function revoke(string $endpoint, string $clientId, string $refreshToken): void
    {
        $this->post($endpoint, [
            'token' => $refreshToken,
            'token_type_hint' => 'refresh_token',
            'client_id' => $clientId,
        ], false);
    }

    /** @param array<string, string> $form */
    private function post(string $url, array $form, bool $refreshing): Response
    {
        try {
            $response = Http::asForm()
                ->timeout((int) config('minepilot.ai_timeout_seconds', ProviderHttp::DEFAULT_TIMEOUT_SECONDS))
                ->post($url, $form);
        } catch (ConnectionException) {
            throw new OAuthFailure(OAuthFailure::REASON_UNAVAILABLE);
        }

        if ($response->failed()) {
            throw new OAuthFailure($this->reason($response, $refreshing));
        }

        return $response;
    }

    private function reason(Response $response, bool $refreshing): string
    {
        $error = $response->json('error');
        $code = is_array($error) ? (string) ($error['code'] ?? '') : (string) $error;

        return match (true) {
            $response->status() >= Status::HTTP_INTERNAL_SERVER_ERROR => OAuthFailure::REASON_UNAVAILABLE,
            $code === 'invalid_client' => OAuthFailure::REASON_INVALID_CLIENT,
            $refreshing && in_array($code, self::UNUSABLE_REFRESH_CODES, true) => OAuthFailure::REASON_REFRESH_REJECTED,
            default => OAuthFailure::REASON_EXCHANGE_FAILED,
        };
    }
}
