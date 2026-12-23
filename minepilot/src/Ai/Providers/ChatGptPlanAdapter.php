<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Providers;

use Closure;
use Illuminate\Http\Client\PendingRequest;
use MinePilot\Ai\Contracts\ProviderAdapter;
use MinePilot\Ai\Dto\ChatRequest;
use MinePilot\Ai\Dto\ChatResponse;
use MinePilot\Ai\Dto\ConnectionTestResult;
use MinePilot\Enums\ProviderType;
use MinePilot\Exceptions\ProviderError;
use MinePilot\Models\AiConnection;

/**
 * A user's ChatGPT Plus/Pro allowance through "Sign in with ChatGPT" (plan section 7a).
 *
 * API: POST https://api.openai.com/v1/responses with the OAuth access token, store=false and
 * stream=true; the SSE stream is read until response.completed. GET /v1/models returns {"models":
 * [{slug, display_name, visibility}]}. Rules read from developers.openai.com/siwc on 2026-12-22: no
 * max_output_tokens/temperature/top_p/user/previous_response_id/metadata, instructions instead of a
 * system message, no file search/code interpreter/MCP/image generation. Web search depends on the
 * account's policy and is not confirmed, so it is never sent. A plan limit stops the run; there is
 * no fallback to an API key. Never logs tokens, prompts or responses.
 */
final class ChatGptPlanAdapter implements ProviderAdapter
{
    private const BASE_URL = 'https://api.openai.com/v1';
    private const LISTED_VISIBILITY = 'list';
    private const NAMESPACE = 'minepilot';

    public function __construct(private readonly AiConnection $connection, private readonly AdapterDependencies $deps)
    {
    }

    public function type(): ProviderType
    {
        return ProviderType::ChatGptPlan;
    }

    public function chat(ChatRequest $request): ChatResponse
    {
        return $this->flagging(fn (): ChatResponse => $this->send($request));
    }

    private function send(ChatRequest $request): ChatResponse
    {
        $payload = $this->deps->responses->payload($request, false, false);
        $payload['stream'] = true;
        $payload = $this->withNamespace($payload);

        $response = $this->deps->http->post($this->http(['Accept' => 'text/event-stream']), self::BASE_URL.'/responses', $payload, true);

        return $this->deps->responses->parse($this->deps->sse->completedResponse($response->body()));
    }

    /**
     * The plan API wants function tools grouped in a namespace; earlier calls must name the same one.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function withNamespace(array $payload): array
    {
        if (isset($payload['tools'])) {
            $payload['tools'] = [[
                'type' => 'namespace',
                'name' => self::NAMESPACE,
                'description' => 'Tools for the Minecraft server this chat is about.',
                'tools' => $payload['tools'],
            ]];
        }
        $payload['input'] = array_map(
            static fn (array $item): array => ($item['type'] ?? '') === 'function_call' ? $item + ['namespace' => self::NAMESPACE] : $item,
            $payload['input'],
        );

        return $payload;
    }

    public function listModels(): array
    {
        return $this->flagging($this->fetchModels(...));
    }

    /** @return list<\MinePilot\Ai\Dto\ModelInfo> */
    private function fetchModels(): array
    {
        try {
            $rows = (array) $this->deps->http->get($this->http(), self::BASE_URL.'/models', true)->json('models', []);
        } catch (ProviderError $error) {
            if ($error->kind === ProviderError::KIND_REAUTH_REQUIRED) {
                throw $error; // a dead sign-in must not be hidden behind the bundled list
            }

            return $this->deps->models->forProvider(ProviderType::ChatGptPlan);
        }

        $models = [];
        foreach ($rows as $row) {
            $row = (array) $row;
            if (($row['visibility'] ?? '') === self::LISTED_VISIBILITY && isset($row['slug'])) {
                $models[] = $this->deps->models->resolve(ProviderType::ChatGptPlan, (string) $row['slug'], isset($row['display_name']) ? (string) $row['display_name'] : null);
            }
        }

        return $models;
    }

    public function testConnection(): ConnectionTestResult
    {
        try { // not probe(): a 401 must reach flagging() so the card shows "sign in again"
            $this->flagging(fn () => $this->deps->http->get($this->http(), self::BASE_URL.'/models', true));
        } catch (ProviderError $e) { // also the token refresh inside http()
            return new ConnectionTestResult(false, $e->userMessage());
        }

        return new ConnectionTestResult(true, __('minepilot::providers.test.ok'));
    }

    public function supportsNativeWebSearch(): bool
    {
        return false;
    }

    /**
     * Runs a call and, when the answer is "sign in again" (401), stores that on the connection so the
     * AI Connections card shows it. The error is rethrown unchanged.
     *
     * @template T
     *
     * @param  Closure(): T  $call
     * @return T
     */
    private function flagging(Closure $call): mixed
    {
        try {
            return $call();
        } catch (ProviderError $error) {
            if ($error->kind === ProviderError::KIND_REAUTH_REQUIRED) {
                $this->deps->refresher->markNeedsReauth($this->connection);
            }

            throw $error;
        }
    }

    /**
     * @param  array<string, string>  $extra
     *
     * @throws ProviderError when the token cannot be refreshed
     */
    private function http(array $extra = []): PendingRequest
    {
        $token = $this->deps->refresher->accessToken($this->connection);

        return $this->deps->http->request(['Authorization' => 'Bearer '.$token] + $extra);
    }
}
