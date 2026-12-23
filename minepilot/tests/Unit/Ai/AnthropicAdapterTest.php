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
use MinePilot\Ai\Providers\AnthropicAdapter;
use MinePilot\Enums\AuthType;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\ProviderType;
use MinePilot\Exceptions\ProviderError;
use PHPUnit\Framework\Attributes\DataProvider;

final class AnthropicAdapterTest extends AdapterTestCase
{
    private function adapter(): AnthropicAdapter
    {
        return new AnthropicAdapter($this->connection(ProviderType::Anthropic), $this->deps());
    }

    public function test_returns_text_usage_and_web_citations(): void
    {
        Http::fake(['api.anthropic.com/v1/messages' => Http::response([
            'content' => [
                ['type' => 'server_tool_use', 'id' => 'srvtoolu_1', 'name' => 'web_search', 'input' => []],
                ['type' => 'text', 'text' => 'Paper is fast.', 'citations' => [['type' => 'web_search_result_location', 'url' => 'https://papermc.io', 'title' => 'Paper']]],
            ],
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 20, 'cache_read_input_tokens' => 5, 'output_tokens' => 7],
        ])]);

        $response = $this->adapter()->chat($this->chatRequest());

        $this->assertSame('Paper is fast.', $response->text);
        $this->assertSame([25, 7], [$response->usage->inputTokens, $response->usage->outputTokens]);
        $this->assertSame('https://papermc.io', $response->citations[0]->url);
    }

    public function test_sends_headers_system_tools_and_web_search(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => []])]);

        $this->adapter()->chat($this->chatRequest(withTool: true, webSearch: true));
        $sent = $this->sent();

        $this->assertSame('test-key', $sent->header('x-api-key')[0]);
        $this->assertSame('2023-06-01', $sent->header('anthropic-version')[0]);
        $this->assertSame('You are MinePilot.', $sent['system']);
        $this->assertSame(1024, $sent['max_tokens']);
        $this->assertSame('read_file', $sent['tools'][0]['name']);
        $this->assertSame('web_search_20250305', $sent['tools'][1]['type']);
    }

    public function test_maps_tool_use_and_merges_tool_results_into_one_user_message(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'read_file', 'input' => ['path' => 'a.yml']]],
            'stop_reason' => 'tool_use',
        ])]);
        $response = $this->adapter()->chat($this->chatRequest(withTool: true));
        $this->assertSame(StopReason::TOOL_USE, $response->stopReason);
        $this->assertSame(['path' => 'a.yml'], $response->toolCalls[0]->arguments);

        $this->adapter()->chat($this->chatRequest([
            new Message(MessageRole::User, 'go'),
            new Message(MessageRole::Assistant, '', toolCalls: [new ToolCall('toolu_1', 'read_file', []), new ToolCall('toolu_2', 'read_file', [])]),
            new Message(MessageRole::Tool, 'one', toolCallId: 'toolu_1'),
            new Message(MessageRole::Tool, 'two', toolCallId: 'toolu_2'),
        ]));
        $messages = $this->sent(1)['messages'];

        $this->assertCount(3, $messages);
        $this->assertSame('user', $messages[2]['role']);
        $this->assertCount(2, $messages[2]['content']);
        $this->assertSame('toolu_2', $messages[2]['content'][1]['tool_use_id']);
        $this->assertStringContainsString('"input":{}', $this->sent(1)->body()); // empty arguments are an object, not a list
    }

    public function test_a_paused_answer_is_continued(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push('{"content":[{"type":"text","text":"One "},{"type":"server_tool_use","id":"s1","name":"web_search","input":{}}],"stop_reason":"pause_turn","usage":{"input_tokens":3,"output_tokens":1}}')
            ->push(['content' => [['type' => 'text', 'text' => 'two']], 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 4, 'output_tokens' => 2]])]);

        $response = $this->adapter()->chat($this->chatRequest(webSearch: true));

        $this->assertSame(['One two', StopReason::END_TURN, 7, 3], [$response->text, $response->stopReason, $response->usage->inputTokens, $response->usage->outputTokens]);
        $this->assertSame('assistant', $this->sent(1)['messages'][1]['role']);
        $this->assertStringContainsString('"input":{}', $this->sent(1)->body());
    }

    public function test_an_answer_that_stays_paused_stops_after_four_calls(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [], 'stop_reason' => 'pause_turn'])]);

        $this->assertSame(StopReason::MAX_TOKENS, $this->adapter()->chat($this->chatRequest())->stopReason);
        Http::assertSentCount(4);
    }

    public function test_a_refusal_is_an_error_and_blank_text_is_left_out(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [], 'stop_reason' => 'refusal'])]);

        $this->assertProviderError(ProviderError::KIND_BAD_REQUEST, fn () => $this->adapter()->chat($this->chatRequest([
            new Message(MessageRole::User, 'go'),
            new Message(MessageRole::Assistant, "\n\n", toolCalls: [new ToolCall('t1', 'read_file', [])]),
        ])));
        $this->assertSame(['tool_use'], array_column($this->sent()['messages'][1]['content'], 'type'));
    }

    /** @return array<string, array{0: int, 1: array<string, mixed>, 2: string}> */
    public static function errorProvider(): array
    {
        return [
            'auth' => [401, ['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']], ProviderError::KIND_AUTH],
            'rate limit' => [429, ['type' => 'error', 'error' => ['type' => 'rate_limit_error', 'message' => 'slow']], ProviderError::KIND_RATE_LIMIT],
            'context too long' => [400, ['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'prompt is too long: 250000 tokens > 200000 maximum']], ProviderError::KIND_CONTEXT_TOO_LONG],
            'request too large' => [413, ['type' => 'error', 'error' => ['type' => 'request_too_large', 'message' => 'big']], ProviderError::KIND_CONTEXT_TOO_LONG],
            'bad request' => [400, ['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'messages: field required']], ProviderError::KIND_BAD_REQUEST],
            'overloaded' => [529, ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'busy']], ProviderError::KIND_UNAVAILABLE],
        ];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('errorProvider')]
    public function test_maps_errors(int $status, array $body, string $kind): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response($body, $status)]);

        $this->assertProviderError($kind, fn () => $this->adapter()->chat($this->chatRequest()));
    }

    public function test_lists_models_with_display_names(): void
    {
        Http::fake(['api.anthropic.com/v1/models*' => Http::response(['data' => [['id' => 'claude-sonnet-5-5', 'display_name' => 'Claude Sonnet 5.5']]])]);

        $models = $this->adapter()->listModels();

        $this->assertSame('claude-sonnet-5-5', $models[0]->id);
        $this->assertSame(200000, $models[0]->contextWindow);
        $this->assertTrue($this->adapter()->testConnection()->ok);
    }

    public function test_has_no_oauth_login_and_supports_native_web_search(): void
    {
        $this->assertSame(ProviderType::Anthropic, $this->adapter()->type());
        $this->assertTrue($this->adapter()->supportsNativeWebSearch());
        $this->assertSame(AuthType::ApiKey, ProviderType::Anthropic->defaultAuthType());
    }
}
