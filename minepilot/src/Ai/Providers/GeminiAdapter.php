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
 * Google Gemini with an API key (Gemini Developer API).
 *
 * API: POST https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent with
 * header x-goog-api-key (API version v1beta; read from aistudio.google.com on 2026-12-22).
 * Function tools use functionDeclarations, GET /v1beta/models lists models. Never logs prompts, responses or the key.
 */
final class GeminiAdapter implements ProviderAdapter
{
    private const BASE_URL = 'https://generativelanguage.googleapis.com/v1beta';
    private const MODELS_PAGE_SIZE = 1000;
    private const GENERATE_METHOD = 'generateContent';
    private const MODEL_NAME_PREFIX = 'models/';

    private readonly string $apiKey;

    public function __construct(AiConnection $connection, private readonly AdapterDependencies $deps)
    {
        $this->apiKey = (string) ($connection->credentials['api_key'] ?? '');
    }

    public function type(): ProviderType
    {
        return ProviderType::Gemini;
    }

    public function chat(ChatRequest $request): ChatResponse
    {
        $url = self::BASE_URL.'/models/'.rawurlencode($request->model).':'.self::GENERATE_METHOD;
        $response = $this->deps->http->post($this->http(), $url, $this->deps->gemini->payload($request));

        return $this->deps->gemini->parse((array) $response->json());
    }

    public function listModels(): array
    {
        try {
            $data = (array) $this->deps->http->get($this->http(), $this->modelsUrl())->json('models', []);
        } catch (ProviderError) {
            return $this->deps->models->forProvider(ProviderType::Gemini);
        }

        $models = [];
        foreach ($data as $row) {
            $row = (array) $row;
            if (in_array(self::GENERATE_METHOD, (array) ($row['supportedGenerationMethods'] ?? []), true)) {
                $models[] = $this->model($row);
            }
        }

        return $models;
    }

    public function testConnection(): ConnectionTestResult
    {
        return $this->deps->http->probe($this->http(), $this->modelsUrl());
    }

    public function supportsNativeWebSearch(): bool
    {
        // Every chat step sends function tools, and Gemini refuses googleSearch next to them without the preview-only
        // includeServerSideToolInvocations flag (Gemini 3 and later).
        return false;
    }

    /** @param array<string, mixed> $row one entry of the models list */
    private function model(array $row): ModelInfo
    {
        $id = preg_replace('#^'.self::MODEL_NAME_PREFIX.'#', '', (string) ($row['name'] ?? '')) ?? '';
        $info = $this->deps->models->resolve(ProviderType::Gemini, $id, isset($row['displayName']) ? (string) $row['displayName'] : null);
        $limit = (int) ($row['inputTokenLimit'] ?? 0);

        // The live input limit is more exact than the bundled value.
        return $limit > 0
            ? new ModelInfo($info->id, $info->label, $info->tier, $limit, $info->supportsImages, $info->supportsTools)
            : $info;
    }

    private function modelsUrl(): string
    {
        return self::BASE_URL.'/models?pageSize='.self::MODELS_PAGE_SIZE;
    }

    private function http(): PendingRequest
    {
        return $this->deps->http->request(['x-goog-api-key' => $this->apiKey]);
    }
}
