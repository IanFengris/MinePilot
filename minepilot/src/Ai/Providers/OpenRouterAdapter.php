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
use MinePilot\Ai\Dto\ModelInfo;
use MinePilot\Enums\ProviderType;
use MinePilot\Exceptions\ProviderError;
use MinePilot\Models\AiConnection;

/**
 * OpenRouter with an API key, through its OpenAI-compatible chat/completions endpoint.
 *
 * API: POST https://openrouter.ai/api/v1/chat/completions, GET /api/v1/models (read from
 * openrouter.ai/docs on 2026-12-22). Web search is the server tool "openrouter:web_search". No HTTP-Referer is sent, so
 * the panel URL is not shared; X-Title only names the app. Never logs prompts, responses or the key.
 */
final class OpenRouterAdapter implements ProviderAdapter
{
    private const BASE_URL = 'https://openrouter.ai/api/v1';
    private const APP_TITLE = 'MinePilot';

    private readonly string $apiKey;

    public function __construct(AiConnection $connection, private readonly AdapterDependencies $deps)
    {
        $this->apiKey = (string) ($connection->credentials['api_key'] ?? '');
    }

    public function type(): ProviderType
    {
        return ProviderType::OpenRouter;
    }

    public function chat(ChatRequest $request): ChatResponse
    {
        $payload = $this->deps->chatCompletions->payload($request);
        $response = $this->deps->http->post($this->http(), self::BASE_URL.'/chat/completions', $payload);

        return $this->deps->chatCompletions->parse((array) $response->json());
    }

    public function listModels(): array
    {
        try {
            $data = (array) $this->deps->http->get($this->http(), self::BASE_URL.'/models')->json('data', []);
        } catch (ProviderError) {
            return $this->deps->models->forProvider(ProviderType::OpenRouter);
        }

        $models = [];
        foreach ($data as $row) {
            $row = (array) $row;
            // MinePilot cannot work without tool calling, so models that lack it are not offered.
            if (in_array('tools', (array) ($row['supported_parameters'] ?? []), true)) {
                $models[] = $this->model($row);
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

    /** @param array<string, mixed> $row one entry of the models list */
    private function model(array $row): ModelInfo
    {
        $info = $this->deps->models->resolve(ProviderType::OpenRouter, (string) ($row['id'] ?? ''), isset($row['name']) ? (string) $row['name'] : null);
        $context = (int) ($row['context_length'] ?? 0);
        $images = in_array('image', (array) (((array) ($row['architecture'] ?? []))['input_modalities'] ?? []), true);

        return new ModelInfo($info->id, $info->label, $info->tier, $context > 0 ? $context : $info->contextWindow, $images || $info->supportsImages, true);
    }

    private function http(): PendingRequest
    {
        return $this->deps->http->request(['Authorization' => 'Bearer '.$this->apiKey, 'X-Title' => self::APP_TITLE]);
    }
}
