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
use MinePilot\Ai\Providers\OpenAiAdapter;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\ModelTier;
use MinePilot\Enums\ProviderType;
use MinePilot\Exceptions\ProviderError;
use PHPUnit\Framework\Attributes\DataProvider;

final class OpenAiAdapterTest extends AdapterTestCase
{
    private function adapter(): OpenAiAdapter
    {
        return new OpenAiAdapter($this->connection(ProviderType::OpenAi), $this->deps());
    }

    public function test_returns_text_usage_and_citations(): void
    {
        Http::fake(['api.openai.com/v1/responses' => Http::response([
            'status' => 'completed',
            'output' => [['type' => 'message', 'content' => [[
                'type' => 'output_text', 'text' => 'Hi there',
                'annotations' => [['type' => 'url_citation', 'url' => 'https://example.com', 'title' => 'Example']],
            ]]]],
            'usage' => ['input_tokens' => 12, 'output_tokens' => 3],
        ])]);

        $response = $this->adapter()->chat($this->chatRequest());

        $this->assertSame('Hi there', $response->text);
        $this->assertSame(StopReason::END_TURN, $response->stopReason);
        $this->assertSame([12, 3], [$response->usage->inputTokens, $response->usage->outputTokens]);
        $this->assertSame('https://example.com', $response->citations[0]->url);
    }

    public function test_sends_key_instructions_tools_and_web_search(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['output' => []])]);

        $this->adapter()->chat($this->chatRequest(withTool: true, webSearch: true));
        $sent = $this->sent();

        $this->assertSame('Bearer test-key', $sent->header('Authorization')[0]);
        $this->assertSame('You are MinePilot.', $sent['instructions']);
        $this->assertFalse($sent['store']);
        $this->assertSame(1024, $sent['max_output_tokens']);
        $this->assertSame('function', $sent['tools'][0]['type']);
        $this->assertSame('web_search', $sent['tools'][1]['type']);
    }

    public function test_maps_tool_calls_and_sends_tool_results_back(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['output' => [
            ['type' => 'function_call', 'call_id' => 'call_1', 'name' => 'read_file', 'arguments' => '{"path":"server.properties"}'],
        ]])]);

        $response = $this->adapter()->chat($this->chatRequest(withTool: true));

        $this->assertSame(StopReason::TOOL_USE, $response->stopReason);
        $this->assertSame('call_1', $response->toolCalls[0]->id);
        $this->assertSame(['path' => 'server.properties'], $response->toolCalls[0]->arguments);

        $this->adapter()->chat($this->chatRequest([
            new Message(MessageRole::User, 'read it'),
            new Message(MessageRole::Assistant, '', toolCalls: [new ToolCall('call_1', 'read_file', [])]),
            new Message(MessageRole::Tool, 'motd=Hi', toolCallId: 'call_1'),
        ]));
        $input = $this->sent(1)['input'];

        $this->assertSame('function_call', $input[1]['type']);
        $this->assertSame('{}', $input[1]['arguments']); // empty arguments are an object, not a list
        $this->assertSame(['type' => 'function_call_output', 'call_id' => 'call_1', 'output' => 'motd=Hi'], $input[2]);
    }

    /** @return array<string, array{0: int, 1: array<string, mixed>, 2: string}> */
    public static function errorProvider(): array
    {
        return [
            'auth' => [401, ['error' => ['code' => 'invalid_api_key', 'message' => 'bad key']], ProviderError::KIND_AUTH],
            'rate limit' => [429, ['error' => ['code' => 'rate_limit_exceeded', 'message' => 'slow down']], ProviderError::KIND_RATE_LIMIT],
            'context too long' => [400, ['error' => ['code' => 'context_length_exceeded', 'message' => 'too long']], ProviderError::KIND_CONTEXT_TOO_LONG],
            'bad request' => [400, ['error' => ['code' => 'invalid_value', 'message' => 'nope']], ProviderError::KIND_BAD_REQUEST],
            'unavailable' => [503, ['error' => ['message' => 'overloaded']], ProviderError::KIND_UNAVAILABLE],
        ];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('errorProvider')]
    public function test_maps_errors(int $status, array $body, string $kind): void
    {
        Http::fake(['api.openai.com/*' => Http::response($body, $status)]);

        $this->assertProviderError($kind, fn () => $this->adapter()->chat($this->chatRequest()));
    }

    public function test_connection_failure_is_unavailable(): void
    {
        $this->failConnection('api.openai.com/*');

        $this->assertProviderError(ProviderError::KIND_UNAVAILABLE, fn () => $this->adapter()->chat($this->chatRequest()));
        $this->assertFalse($this->adapter()->testConnection()->ok);
    }

    public function test_lists_only_chat_models_and_uses_bundled_data(): void
    {
        Http::fake(['api.openai.com/v1/models' => Http::response(['data' => [
            ['id' => 'gpt-6.3-astra'], ['id' => 'text-embedding-3-large'], ['id' => 'gpt-6-luna-audio'], ['id' => 'gpt-future-x'],
        ]])]);

        $models = $this->adapter()->listModels();

        $this->assertSame(['gpt-6.3-astra', 'gpt-future-x'], array_map(fn ($m) => $m->id, $models));
        $this->assertSame(ModelTier::Reasoning, $models[0]->tier);
        $this->assertSame(ModelTier::Standard, $models[1]->tier); // unknown model defaults
        $this->assertSame(32000, $models[1]->contextWindow);
    }

    public function test_falls_back_to_bundled_models_when_listing_fails(): void
    {
        Http::fake(['api.openai.com/*' => Http::response([], 500)]);

        $this->assertNotEmpty($this->adapter()->listModels());
    }

    public function test_test_connection_reports_success(): void
    {
        Http::fake(['api.openai.com/v1/models' => Http::response(['data' => []])]);

        $this->assertTrue($this->adapter()->testConnection()->ok);
    }
}
