<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Providers;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use MinePilot\Ai\Contracts\ProviderAdapter;
use MinePilot\Ai\Dto\ChatRequest;
use MinePilot\Ai\Dto\ChatResponse;
use MinePilot\Ai\Dto\ConnectionTestResult;
use MinePilot\Enums\ProviderType;
use MinePilot\Exceptions\ProviderError;
use MinePilot\Exceptions\UnsafeUrl;
use MinePilot\Models\AiConnection;

/**
 * A self-hosted Ollama server. The base URL is user supplied, so it is validated when the connection
 * is saved AND again before every use (the admin switch or DNS may have changed since); redirects
 * are never followed. A refusal surfaces as a ProviderError.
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

        // Embedding models cannot chat; "Auto" must never pick one.
        $data = array_filter($data, static fn ($row): bool => preg_match('/embed|bert|minilm|(^|\/)bge/i', (string) (((array) $row)['name'] ?? '')) !== 1);

        // Context windows would need one /api/show call per model, so bundled/default values are used.
        return array_map(fn ($row) => $this->deps->models->resolve(ProviderType::Ollama, (string) (((array) $row)['name'] ?? '')), array_values($data));
    }

    public function testConnection(): ConnectionTestResult
    {
        try {
            $result = $this->deps->http->probe($this->http(), $this->baseUrl.'/api/tags');
        } catch (ProviderError) { // the URL check failed
            $result = new ConnectionTestResult(false, '');
        }

        // One generic text: different errors for refused/timeout/HTTP status would make this button a port scanner.
        return $result->ok ? $result : new ConnectionTestResult(false, __('minepilot::providers.test.ollama_failed'));
    }

    public function supportsNativeWebSearch(): bool
    {
        return false;
    }

    /** @throws ProviderError when the stored base URL is no longer allowed */
    private function http(): PendingRequest
    {
        $allowPrivate = (bool) config('minepilot.allow_private_ollama');
        try {
            $target = $this->deps->urls->assertSafe($this->baseUrl, $allowPrivate);
        } catch (UnsafeUrl) {
            throw new ProviderError(ProviderError::KIND_BAD_REQUEST, 'Ollama base URL is not allowed');
        }

        $max = (int) config('minepilot.ollama_max_response_bytes');
        // SECURITY: the server is user supplied, so a huge answer is cut off before it fills the worker. Compressed
        // answers are not asked for or unpacked, or a small download could still grow without limit.
        $request = $this->deps->http->request($this->apiKey === '' ? [] : ['Authorization' => 'Bearer '.$this->apiKey], false)
            ->withOptions([
                'decode_content' => false,
                'progress' => static function (mixed $total = 0, mixed $now = 0) use ($max): void {
                    if ((int) $total > $max || (int) $now > $max) {
                        throw new ProviderError(ProviderError::KIND_BAD_REQUEST, 'Ollama response too large');
                    }
                },
            ]);
        if ($allowPrivate) {
            return $request;
        }

        // SECURITY: connect to the vetted address, curl must not resolve the name again. Timeouts stay ProviderHttp's.
        return $request->withOptions(Arr::except($this->deps->pinned->build($target, 0), ['timeout', 'connect_timeout']));
    }
}
