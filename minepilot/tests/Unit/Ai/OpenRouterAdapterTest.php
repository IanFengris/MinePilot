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
use MinePilot\Ai\Providers\OpenRouterAdapter;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\ProviderType;
use MinePilot\Exceptions\ProviderError;
use PHPUnit\Framework\Attributes\DataProvider;

final class OpenRouterAdapterTest extends AdapterTestCase
{
    private function adapter(): OpenRouterAdapter
    {
        return new OpenRouterAdapter($this->connection(ProviderType::OpenRouter), $this->deps());
    }

    public function test_returns_text_usage_and_citations(): void
    {
        Http::fake(['openrouter.ai/api/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => 'Hello', 'annotations' => [['type' => 'url_citation', 'url_citation' => ['url' => 'https://a.b', 'title' => 'T']]]], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 8, 'completion_tokens' => 2],
        ])]);

        $response = $this->adapter()->chat($this->chatRequest());

        $this->assertSame('Hello', $response->text);
        $this->assertSame([8, 2], [$response->usage->inputTokens, $response->usage->outputTokens]);
        $this->assertSame('https://a.b', $response->citations[0]->url);
    }

    public function test_sends_system_message_tools_and_web_search(): void
    {
        Http::fake(['openrouter.ai/*' => Http::response(['choices' => [['message' => ['content' => '']]]])]);

        $this->adapter()->chat($this->chatRequest(withTool: true, webSearch: true));
        $sent = $this->sent();

        $this->assertSame('Bearer test-key', $sent->header('Authorization')[0]);
        $this->assertSame(['role' => 'system', 'content' => 'You are MinePilot.'], $sent['messages'][0]);
        $this->assertSame('read_file', $sent['tools'][0]['function']['name']);
        $this->assertSame(['type' => 'openrouter:web_search'], $sent['tools'][1]);
        $this->assertArrayNotHasKey('plugins', $sent->data());
        $this->assertSame(1024, $sent['max_tokens']);
    }

    public function test_signed_reasoning_goes_back_unchanged(): void
    {
        $details = [['type' => 'reasoning.encrypted', 'data' => 'sig==', 'format' => 'google-gemini-v1', 'index' => 0]];
        Http::fake(['openrouter.ai/*' => Http::response(['choices' => [['message' => ['content' => 'x', 'reasoning_details' => $details]]]])]);

        $response = $this->adapter()->chat($this->chatRequest());
        $this->adapter()->chat($this->chatRequest([new Message(MessageRole::Assistant, 'x', reasoning: $response->reasoning)]));

        $this->assertSame($details, $this->sent(1)['messages'][1]['reasoning_details']);
    }

    public function test_a_cut_answer_with_tool_calls_counts_as_cut(): void
    {
        Http::fake(['openrouter.ai/*' => Http::response(['choices' => [[
            'message' => ['content' => null, 'tool_calls' => [['id' => 'c1', 'function' => ['name' => 'read_file', 'arguments' => '{"pa']]]],
            'finish_reason' => 'length',
        ]]])]);

        $this->assertSame(StopReason::MAX_TOKENS, $this->adapter()->chat($this->chatRequest(withTool: true))->stopReason);
    }

    public function test_maps_tool_calls_both_ways(): void
    {
        Http::fake(['openrouter.ai/*' => Http::response(['choices' => [[
            'message' => ['content' => null, 'tool_calls' => [['id' => 'c1', 'type' => 'function', 'function' => ['name' => 'read_file', 'arguments' => '{"path":"x"}']]]],
            'finish_reason' => 'tool_calls',
        ]]])]);

        $response = $this->adapter()->chat($this->chatRequest(withTool: true));
        $this->assertSame(StopReason::TOOL_USE, $response->stopReason);
        $this->assertSame(['path' => 'x'], $response->toolCalls[0]->arguments);

        $this->adapter()->chat($this->chatRequest([
            new Message(MessageRole::Assistant, '', toolCalls: [new ToolCall('c1', 'read_file', [])]),
            new Message(MessageRole::Tool, 'out', toolCallId: 'c1'),
        ]));
        $messages = $this->sent(1)['messages'];

        $this->assertSame('{}', $messages[1]['tool_calls'][0]['function']['arguments']);
        $this->assertSame(['role' => 'tool', 'tool_call_id' => 'c1', 'content' => 'out'], $messages[2]);
    }

    /** @return array<string, array{0: int, 1: array<string, mixed>, 2: string}> */
    public static function errorProvider(): array
    {
        return [
            'auth' => [401, ['error' => ['code' => 401, 'message' => 'No auth credentials found']], ProviderError::KIND_AUTH],
            'out of credits' => [402, ['error' => ['code' => 402, 'message' => 'Insufficient credits']], ProviderError::KIND_RATE_LIMIT],
            'rate limit' => [429, ['error' => ['code' => 429, 'message' => 'Rate limited']], ProviderError::KIND_RATE_LIMIT],
            'context too long' => [400, ['error' => ['code' => 400, 'message' => 'maximum context length is 8192 tokens']], ProviderError::KIND_CONTEXT_TOO_LONG],
            'bad request' => [400, ['error' => ['code' => 400, 'message' => 'Invalid parameter']], ProviderError::KIND_BAD_REQUEST],
            'unavailable' => [502, ['error' => ['code' => 502, 'message' => 'Provider returned error']], ProviderError::KIND_UNAVAILABLE],
        ];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('errorProvider')]
    public function test_maps_errors(int $status, array $body, string $kind): void
    {
        Http::fake(['openrouter.ai/*' => Http::response($body, $status)]);

        $this->assertProviderError($kind, fn () => $this->adapter()->chat($this->chatRequest()));
    }

    public function test_error_inside_a_200_response_is_mapped(): void
    {
        Http::fake(['openrouter.ai/*' => Http::response(['error' => ['code' => 429, 'message' => 'Rate limited upstream']])]);

        $this->assertProviderError(ProviderError::KIND_RATE_LIMIT, fn () => $this->adapter()->chat($this->chatRequest()));
    }

    public function test_lists_only_models_with_tool_support(): void
    {
        Http::fake(['openrouter.ai/api/v1/models' => Http::response(['data' => [
            ['id' => 'a/with-tools', 'name' => 'With tools', 'context_length' => 64000, 'architecture' => ['input_modalities' => ['text', 'image']], 'supported_parameters' => ['tools', 'max_tokens']],
            ['id' => 'a/no-tools', 'name' => 'No tools', 'supported_parameters' => ['max_tokens']],
        ]])]);

        $models = $this->adapter()->listModels();

        $this->assertCount(1, $models);
        $this->assertSame([64000, true], [$models[0]->contextWindow, $models[0]->supportsImages]);
    }
}
