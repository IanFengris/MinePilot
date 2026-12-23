<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Providers;

use Illuminate\Http\Client\PendingRequest;
use MinePilot\Ai\Contracts\ProviderAdapter;
use MinePilot\Ai\Dto\ChatRequest;
use MinePilot\Ai\Dto\ChatResponse;
use MinePilot\Ai\Dto\ConnectionTestResult;
use MinePilot\Enums\ProviderType;
use MinePilot\Exceptions\ProviderError;
use MinePilot\Models\AiConnection;

/**
 * OpenAI with a user's API key, through the Responses API.
 *
 * API: POST https://api.openai.com/v1/responses (Responses API, no version header; the version is
 * the /v1 path), GET /v1/models. Read from developers.openai.com on 2026-12-22: function tools use
 * type "function", web search is the "web_search" tool, function results go back as
 * "function_call_output" items. Never logs prompts, responses or the key.
 */
final class OpenAiAdapter implements ProviderAdapter
{
    private const BASE_URL = 'https://api.openai.com/v1';

    /** Chat model ids; the /models list also contains embeddings, speech, image and moderation models. */
    private const CHAT_MODEL_PATTERN = '/^(gpt-|o\d|chatgpt-)/';
    private const NON_CHAT_PATTERN = '/(audio|realtime|transcribe|tts|image|embed|moderation|search|instruct|codex)/';

    private readonly string $apiKey;

    public function __construct(AiConnection $connection, private readonly AdapterDependencies $deps)
    {
        $this->apiKey = (string) ($connection->credentials['api_key'] ?? '');
    }

    public function type(): ProviderType
    {
        return ProviderType::OpenAi;
    }

    public function chat(ChatRequest $request): ChatResponse
    {
        $payload = $this->deps->responses->payload($request, true, $request->nativeWebSearch);
        $response = $this->deps->http->post($this->http(), self::BASE_URL.'/responses', $payload);

        return $this->deps->responses->parse((array) $response->json());
    }

    public function listModels(): array
    {
        try {
            $data = (array) $this->deps->http->get($this->http(), self::BASE_URL.'/models')->json('data', []);
        } catch (ProviderError) {
            return $this->deps->models->forProvider(ProviderType::OpenAi);
        }

        $models = [];
        foreach ($data as $row) {
            $id = (string) (((array) $row)['id'] ?? '');
            if (preg_match(self::CHAT_MODEL_PATTERN, $id) === 1 && preg_match(self::NON_CHAT_PATTERN, $id) !== 1) {
                $models[] = $this->deps->models->resolve(ProviderType::OpenAi, $id);
            }
        }

        return $models;
    }

    public function testConnection(): ConnectionTestResult
    {
        return $this->deps->http->probe($this->http(), self::BASE_URL.'/models');
    }

    public function supportsNativeWebSearch(): bool
    {
        return true;
    }

    private function http(): PendingRequest
    {
        return $this->deps->http->request(['Authorization' => 'Bearer '.$this->apiKey]);
    }
}
