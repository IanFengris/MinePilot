<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use MinePilot\Ai\Dto\ConnectionTestResult;
use MinePilot\Exceptions\ProviderError;
use MinePilot\Exceptions\UnsafeUrl;

/**
 * The single place that sends HTTP requests to AI APIs. It owns the timeout and turns every
 * failure into a ProviderError. The hosts are fixed per adapter (only Ollama's is user supplied).
 */
final class ProviderHttp
{
    /** Used when config('minepilot.ai_timeout_seconds') is not set. */
    public const DEFAULT_TIMEOUT_SECONDS = 120;

    public function __construct(private readonly ProviderErrorMapper $errors)
    {
    }

    /**
     * @param  array<string, string>  $headers
     * @param  bool  $followRedirects  false for user supplied hosts (Ollama): a public URL must not bounce to an internal one
     */
    public function request(array $headers, bool $followRedirects = true): PendingRequest
    {
        $request = Http::timeout((int) config('minepilot.ai_timeout_seconds', self::DEFAULT_TIMEOUT_SECONDS))
            ->withHeaders(array_merge(['Accept' => 'application/json'], $headers));

        return $followRedirects ? $request : $request->withoutRedirecting();
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws ProviderError
     */
    public function post(PendingRequest $request, string $url, array $payload, bool $oauth = false): Response
    {
        try {
            $response = $request->post($url, $payload);
        } catch (ConnectionException|UnsafeUrl) { // UnsafeUrl: a pinned request reached another address
            throw $this->errors->unavailable('connection');
        }

        return $this->checked($response, $oauth);
    }

    /**
     * Used for model lists and connection tests only, which may run while a page renders: short timeout.
     *
     * @throws ProviderError
     */
    public function get(PendingRequest $request, string $url, bool $oauth = false): Response
    {
        try {
            $response = $request->timeout((int) config('minepilot.model_list_timeout_seconds'))->get($url);
        } catch (ConnectionException|UnsafeUrl) { // UnsafeUrl: a pinned request reached another address
            throw $this->errors->unavailable('connection');
        }

        return $this->checked($response, $oauth);
    }

    /** Runs a cheap GET and reports the outcome as a test result (never throws). */
    public function probe(PendingRequest $request, string $url, bool $oauth = false): ConnectionTestResult
    {
        try {
            $this->get($request, $url, $oauth);
        } catch (ProviderError $e) {
            return new ConnectionTestResult(false, $e->userMessage());
        }

        return new ConnectionTestResult(true, __('minepilot::providers.test.ok'));
    }

    private function checked(Response $response, bool $oauth): Response
    {
        // A 3xx only reaches here when redirects are disabled; it is never a usable answer.
        if ($response->failed() || $response->redirect()) {
            throw $this->errors->fromResponse($response, $oauth);
        }

        return $response;
    }
}
