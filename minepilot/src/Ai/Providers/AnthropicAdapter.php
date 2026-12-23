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
 * Anthropic (Claude) with an API key only. There is no Claude subscription or OAuth login (decision 6).
 *
 * API: POST https://api.anthropic.com/v1/messages with headers x-api-key and
 * anthropic-version: 2023-06-01 (read from platform.claude.com on 2026-12-22); GET /v1/models.
 * Web search is the server tool "web_search_20250305". Never logs prompts, responses or the key.
 */
final class AnthropicAdapter implements ProviderAdapter
{
    private const BASE_URL = 'https://api.anthropic.com/v1';
    private const API_VERSION = '2023-06-01';

    /** The models endpoint pages at 20 by default; ask for the maximum. */
    private const MODELS_PAGE_SIZE = 1000;

    private readonly string $apiKey;

    public function __construct(AiConnection $connection, private readonly AdapterDependencies $deps)
    {
        $this->apiKey = (string) ($connection->credentials['api_key'] ?? '');
    }

    public function type(): ProviderType
    {
        return ProviderType::Anthropic;
    }

    public function chat(ChatRequest $request): ChatResponse
    {
        $response = $this->deps->http->post($this->http(), self::BASE_URL.'/messages', $this->deps->anthropic->payload($request));

        return $this->deps->anthropic->parse((array) $response->json());
    }

    public function listModels(): array
    {
        try {
            $data = (array) $this->deps->http->get($this->http(), $this->modelsUrl())->json('data', []);
        } catch (ProviderError) {
            return $this->deps->models->forProvider(ProviderType::Anthropic);
        }

        return array_map(function ($row): ModelInfo {
            $row = (array) $row;

            return $this->deps->models->resolve(ProviderType::Anthropic, (string) ($row['id'] ?? ''), isset($row['display_name']) ? (string) $row['display_name'] : null);
        }, $data);
    }

    public function testConnection(): ConnectionTestResult
    {
        return $this->deps->http->probe($this->http(), $this->modelsUrl());
    }

    public function supportsNativeWebSearch(): bool
    {
        return true;
    }

    private function modelsUrl(): string
    {
        return self::BASE_URL.'/models?limit='.self::MODELS_PAGE_SIZE;
    }

    private function http(): PendingRequest
    {
        return $this->deps->http->request(['x-api-key' => $this->apiKey, 'anthropic-version' => self::API_VERSION]);
    }
}
