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
 * A self-hosted Ollama server. The base URL is user supplied; it is validated when the connection
 * is saved (ConnectionService, UrlValidator), not here.
 *
 * API: POST {base}/api/chat (stream=false) and GET {base}/api/tags (read from the Ollama API docs
 * on 2026-12-22). An optional bearer key is sent when one is stored (reverse proxies, Ollama cloud).
 * Never logs prompts, responses or the key.
 */
final class OllamaAdapter implements ProviderAdapter
{
    private readonly string $baseUrl;
    private readonly string $apiKey;

    public function __construct(AiConnection $connection, private readonly AdapterDependencies $deps)
    {
        $this->baseUrl = rtrim((string) $connection->base_url, '/');
        $this->apiKey = (string) ($connection->credentials['api_key'] ?? '');
    }

    public function type(): ProviderType
    {
        return ProviderType::Ollama;
    }

    public function chat(ChatRequest $request): ChatResponse
    {
        $response = $this->deps->http->post($this->http(), $this->baseUrl.'/api/chat', $this->deps->ollama->payload($request));

        return $this->deps->ollama->parse((array) $response->json());
    }

    public function listModels(): array
    {
        try {
            $data = (array) $this->deps->http->get($this->http(), $this->baseUrl.'/api/tags')->json('models', []);
        } catch (ProviderError) {
            return $this->deps->models->forProvider(ProviderType::Ollama);
        }

        // Context windows would need one /api/show call per model, so bundled/default values are used.
        return array_map(fn ($row) => $this->deps->models->resolve(ProviderType::Ollama, (string) (((array) $row)['name'] ?? '')), $data);
    }

    public function testConnection(): ConnectionTestResult
    {
        return $this->deps->http->probe($this->http(), $this->baseUrl.'/api/tags');
    }

    public function supportsNativeWebSearch(): bool
    {
        return false;
    }

    private function http(): PendingRequest
    {
        return $this->deps->http->request($this->apiKey === '' ? [] : ['Authorization' => 'Bearer '.$this->apiKey]);
    }
}
