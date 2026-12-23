<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Providers;

use Illuminate\Http\Client\Response;
use MinePilot\Exceptions\ProviderError;
use Symfony\Component\HttpFoundation\Response as Http;

/**
 * Turns provider failures (HTTP status + error body) into ProviderError kinds.
 * Never puts the provider's message in the exception: it may echo prompt content.
 */
final class ProviderErrorMapper
{
    /** Provider-specific error codes that decide the kind regardless of the HTTP status. */
    private const CODE_KINDS = [
        'subscription_sharing_usage_limit_exceeded' => ProviderError::KIND_PLAN_LIMIT,
        'subscription_sharing_usage_unavailable' => ProviderError::KIND_UNAVAILABLE,
        'subscription_sharing_user_unavailable' => ProviderError::KIND_UNAVAILABLE,
        'subscription_sharing_unsupported_capability' => ProviderError::KIND_BAD_REQUEST,
        'subscription_sharing_route_not_supported' => ProviderError::KIND_BAD_REQUEST,
        'subscription_sharing_user_not_eligible' => ProviderError::KIND_AUTH,
        'subscription_sharing_invalid_user' => ProviderError::KIND_REAUTH_REQUIRED,
        'chatpass_v2_scope_not_authorized' => ProviderError::KIND_AUTH,
        'chatpass_v2_invalid_authorization_context' => ProviderError::KIND_AUTH,
        'context_length_exceeded' => ProviderError::KIND_CONTEXT_TOO_LONG,
        'insufficient_quota' => ProviderError::KIND_RATE_LIMIT,
        'invalid_api_key' => ProviderError::KIND_AUTH,
    ];

    /** Messages that mean "the prompt does not fit" (providers answer 400 with free text). */
    private const CONTEXT_PATTERN = '/(context|too long|too many tokens|token count|maximum.{0,30}tokens|exceeds the)/i';

    /** Gemini answers a bad key with 400 and a message instead of 401. */
    private const AUTH_PATTERN = '/(api[ _-]?key|unauthori[sz]ed)/i';

    /** @param  bool  $oauth  a 401 on an OAuth connection means "sign in again" */
    public function fromResponse(Response $response, bool $oauth = false): ProviderError
    {
        $json = $response->json();

        return $this->fromPayload(is_array($json) ? $json : [], $response->status(), $oauth);
    }

    /**
     * @param  array<string, mixed>  $json  an error body, or a stream "error" event
     * @param  int  $status  HTTP status, 0 when the error arrived inside a stream
     */
    public function fromPayload(array $json, int $status = 0, bool $oauth = false): ProviderError
    {
        [$code, $message] = $this->describe($json);

        return new ProviderError(
            $this->kind($status, $code, $message, $oauth),
            sprintf('Provider error (HTTP %d, code "%s")', $status, $code),
        );
    }

    public function unavailable(string $reason): ProviderError
    {
        return new ProviderError(ProviderError::KIND_UNAVAILABLE, 'Provider unavailable: '.$reason);
    }

    private function kind(int $status, string $code, string $message, bool $oauth): string
    {
        if (isset(self::CODE_KINDS[$code])) {
            return self::CODE_KINDS[$code];
        }

        return match (true) {
            $status === Http::HTTP_UNAUTHORIZED => $oauth ? ProviderError::KIND_REAUTH_REQUIRED : ProviderError::KIND_AUTH,
            $status === Http::HTTP_FORBIDDEN => ProviderError::KIND_AUTH,
            $status === Http::HTTP_REQUEST_ENTITY_TOO_LARGE => ProviderError::KIND_CONTEXT_TOO_LONG,
            $status === Http::HTTP_TOO_MANY_REQUESTS, $status === Http::HTTP_PAYMENT_REQUIRED => ProviderError::KIND_RATE_LIMIT,
            $status === Http::HTTP_REQUEST_TIMEOUT, $status >= Http::HTTP_INTERNAL_SERVER_ERROR => ProviderError::KIND_UNAVAILABLE,
            $status === Http::HTTP_BAD_REQUEST && preg_match(self::AUTH_PATTERN, $message) === 1 => ProviderError::KIND_AUTH,
            preg_match(self::CONTEXT_PATTERN, $message) === 1 => ProviderError::KIND_CONTEXT_TOO_LONG,
            default => ProviderError::KIND_BAD_REQUEST,
        };
    }

    /**
     * Reads the error code and message from the different shapes providers use:
     * {"error":{"code|type|status","message"}}, {"error":"text"} (Ollama), {"detail":"text"} or a flat event.
     *
     * @param  array<string, mixed>  $json
     * @return array{0: string, 1: string} code, message
     */
    private function describe(array $json): array
    {
        $error = $json['error'] ?? null;
        if (is_string($error)) {
            return ['', $error];
        }
        if (! is_array($error)) {
            if (isset($json['detail']) && is_string($json['detail'])) {
                return ['', $json['detail']];
            }
            $error = $json;
        }

        $code = '';
        foreach (['code', 'type', 'status'] as $key) {
            if (isset($error[$key]) && is_string($error[$key]) && $error[$key] !== '') {
                $code = $error[$key];
                break;
            }
        }

        return [$code, is_string($error['message'] ?? null) ? $error['message'] : ''];
    }
}
