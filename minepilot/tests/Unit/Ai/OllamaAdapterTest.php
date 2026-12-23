<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Ai;

use Illuminate\Support\Facades\Http;
use MinePilot\Ai\Dto\Message;
use MinePilot\Ai\Dto\StopReason;
use MinePilot\Ai\Dto\ToolCall;
use MinePilot\Ai\Providers\OllamaAdapter;
use MinePilot\Connections\Contracts\UrlValidator;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\ProviderType;
use MinePilot\Exceptions\ProviderError;
use MinePilot\Support\Net\ResolvingUrlValidator;
use MinePilot\Tests\Unit\Connections\ArrayHostResolver;
use PHPUnit\Framework\Attributes\DataProvider;

final class OllamaAdapterTest extends AdapterTestCase
{
    private const BASE = 'http://ollama.test:11434';

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('minepilot.allow_private_ollama', false);
        // ollama.test must resolve to a public address, otherwise the use-time check refuses it.
        $this->app->instance(UrlValidator::class, new ResolvingUrlValidator(new ArrayHostResolver(['ollama.test' => ['93.184.216.34']])));
    }

    private function adapter(array $credentials = []): OllamaAdapter
    {
        return new OllamaAdapter($this->connection(ProviderType::Ollama, $credentials, self::BASE.'/'), $this->deps());
    }

    public function test_returns_text_and_token_counts(): void
    {
        Http::fake([self::BASE.'/api/chat' => Http::response([
            'message' => ['role' => 'assistant', 'content' => 'Hi'], 'done' => true, 'done_reason' => 'stop',
            'prompt_eval_count' => 11, 'eval_count' => 4,
        ])]);

        $response = $this->adapter()->chat($this->chatRequest());
        $sent = $this->sent();

        $this->assertSame('Hi', $response->text);
        $this->assertSame([11, 4], [$response->usage->inputTokens, $response->usage->outputTokens]);
        $this->assertFalse($sent['stream']);
        $this->assertSame(1024, $sent['options']['num_predict']);
        $this->assertSame([], $sent->header('Authorization'));
    }

    public function test_embedding_models_are_not_offered(): void
    {
        Http::fake([self::BASE.'/api/tags' => Http::response(['models' => [['name' => 'nomic-embed-text'], ['name' => 'bge-m3'], ['name' => 'qwen3:8b']]])]);

        $this->assertSame(['qwen3:8b'], array_map(fn ($model) => $model->id, $this->adapter()->listModels()));
    }

    public function test_a_huge_answer_is_cut_off(): void
    {
        config()->set('minepilot.ollama_max_response_bytes', 100);
        $options = [];
        Http::fake(function ($request, array $sent) use (&$options) {
            $options = $sent;

            return Http::response(['message' => ['role' => 'assistant', 'content' => 'Hi'], 'done' => true]);
        });
        $this->adapter()->chat($this->chatRequest());

        $this->assertFalse($options['decode_content']);
        $options['progress'](0, 100);
        $this->assertProviderError(ProviderError::KIND_BAD_REQUEST, fn () => $options['progress'](0, 101));
    }

    public function test_maps_tool_calls_without_ids_and_sends_tool_names_back(): void
    {
        Http::fake([self::BASE.'/api/chat' => Http::response([
            'message' => ['role' => 'assistant', 'content' => '', 'tool_calls' => [['function' => ['name' => 'read_file', 'arguments' => ['path' => 'x']]]]],
            'done_reason' => 'stop',
        ])]);

        $response = $this->adapter()->chat($this->chatRequest(withTool: true));
        $this->assertSame(StopReason::TOOL_USE, $response->stopReason);
        $this->assertSame(['path' => 'x'], $response->toolCalls[0]->arguments);

        $this->adapter()->chat($this->chatRequest([
            new Message(MessageRole::Assistant, '', toolCalls: [new ToolCall('ollama_call_0', 'read_file', [])]),
            new Message(MessageRole::Tool, 'out', toolCallId: 'ollama_call_0'),
        ]));
        $messages = $this->sent(1)['messages'];

        $this->assertSame(['role' => 'tool', 'tool_name' => 'read_file', 'content' => 'out'], $messages[2]);
    }

    public function test_sends_a_bearer_key_only_when_one_is_stored(): void
    {
        Http::fake([self::BASE.'/*' => Http::response(['models' => []])]);

        $this->adapter(['api_key' => 'proxy-key'])->testConnection();

        $this->assertSame('Bearer proxy-key', $this->sent()->header('Authorization')[0]);
    }

    /** @return array<string, array{0: int, 1: array<string, mixed>, 2: string}> */
    public static function errorProvider(): array
    {
        return [
            'auth' => [401, ['error' => 'unauthorized'], ProviderError::KIND_AUTH],
            'rate limit' => [429, ['error' => 'too many requests'], ProviderError::KIND_RATE_LIMIT],
            'context too long' => [400, ['error' => 'prompt too long; exceeded context length'], ProviderError::KIND_CONTEXT_TOO_LONG],
            'unknown model' => [404, ['error' => 'model "x" not found, try pulling it first'], ProviderError::KIND_BAD_REQUEST],
            'unavailable' => [500, ['error' => 'model runner has unexpectedly stopped'], ProviderError::KIND_UNAVAILABLE],
        ];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('errorProvider')]
    public function test_maps_errors(int $status, array $body, string $kind): void
    {
        Http::fake([self::BASE.'/*' => Http::response($body, $status)]);

        $this->assertProviderError($kind, fn () => $this->adapter()->chat($this->chatRequest()));
    }

    public function test_server_that_is_down_is_unavailable(): void
    {
        $this->failConnection(self::BASE.'/*');

        $this->assertProviderError(ProviderError::KIND_UNAVAILABLE, fn () => $this->adapter()->chat($this->chatRequest()));
    }

    public function test_a_stored_private_url_is_refused_at_use_time(): void
    {
        Http::fake();
        $adapter = new OllamaAdapter($this->connection(ProviderType::Ollama, [], 'http://169.254.169.254'), $this->deps());

        $this->assertProviderError(ProviderError::KIND_BAD_REQUEST, fn () => $adapter->chat($this->chatRequest()));
        $this->assertFalse($adapter->testConnection()->ok);
        Http::assertNothingSent();
    }

    public function test_the_connection_is_pinned_to_the_vetted_address(): void
    {
        $options = [];
        Http::fake(function ($request, array $sent) use (&$options) {
            $options = $sent;

            return Http::response(['models' => []]);
        });

        $this->adapter()->listModels();

        $this->assertSame(['ollama.test:11434:93.184.216.34'], $options['curl'][CURLOPT_RESOLVE]);
    }

    public function test_the_probe_gives_one_generic_text_for_an_http_error(): void
    {
        Http::fake([self::BASE.'/*' => Http::response(['error' => 'x'], 500)]);

        $this->assertSame(__('minepilot::providers.test.ollama_failed'), $this->adapter()->testConnection()->message);
    }

    public function test_the_probe_gives_the_same_text_when_the_server_is_unreachable(): void
    {
        $this->failConnection(self::BASE.'/*');

        $this->assertSame(__('minepilot::providers.test.ollama_failed'), $this->adapter()->testConnection()->message);
    }

    public function test_redirects_are_not_followed(): void
    {
        Http::fake([
            self::BASE.'/api/chat' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data']),
            '169.254.169.254/*' => Http::response(['message' => ['content' => 'leak'], 'done_reason' => 'stop']),
        ]);

        $this->assertProviderError(ProviderError::KIND_BAD_REQUEST, fn () => $this->adapter()->chat($this->chatRequest()));
        $this->assertCount(1, Http::recorded());
    }

    public function test_lists_the_models_the_user_pulled(): void
    {
        Http::fake([self::BASE.'/api/tags' => Http::response(['models' => [['name' => 'llama3.1:8b'], ['name' => 'mystery']]])]);

        $models = $this->adapter()->listModels();

        $this->assertSame(['llama3.1:8b', 'mystery'], array_map(fn ($m) => $m->id, $models));
        $this->assertFalse($this->adapter()->supportsNativeWebSearch());
    }
}
