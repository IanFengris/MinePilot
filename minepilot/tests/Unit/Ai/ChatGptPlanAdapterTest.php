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
use MinePilot\Ai\Providers\ChatGptPlanAdapter;
use MinePilot\Connections\OAuth\OAuthCredentials;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\ProviderType;
use MinePilot\Exceptions\ProviderError;
use PHPUnit\Framework\Attributes\DataProvider;

final class ChatGptPlanAdapterTest extends AdapterTestCase
{
    private const URL = 'api.openai.com/v1/responses';

    private function adapter(): ChatGptPlanAdapter
    {
        $credentials = new OAuthCredentials('oaiapp_issued', 'access-1', 'refresh-1', 'id-1', time() + 3600, 'me@example.com', 'sub-1', ['chatgpt.tokens.use.direct'], 'urn:uuid:x');

        return new ChatGptPlanAdapter($this->connection(ProviderType::ChatGptPlan, $credentials->toArray()), $this->deps());
    }

    /** @param list<array<string, mixed>> $events */
    private function sse(array $events): string
    {
        return implode("\n\n", array_map(fn (array $e): string => 'event: '.$e['type']."\ndata: ".json_encode($e), $events))."\n\n";
    }

    /** @return array<string, mixed> */
    private function completed(array $output, array $usage = ['input_tokens' => 5, 'output_tokens' => 2]): array
    {
        return ['type' => 'response.completed', 'response' => ['status' => 'completed', 'output' => $output, 'usage' => $usage]];
    }

    public function test_reads_the_stream_until_completed(): void
    {
        Http::fake([self::URL => Http::response($this->sse([
            ['type' => 'response.output_text.delta', 'delta' => 'Hel'],
            $this->completed([['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Hello']]]]),
        ]))]);

        $response = $this->adapter()->chat($this->chatRequest());

        $this->assertSame('Hello', $response->text);
        $this->assertSame([5, 2], [$response->usage->inputTokens, $response->usage->outputTokens]);
        $this->assertSame(StopReason::END_TURN, $response->stopReason);
    }

    public function test_request_body_follows_the_plan_rules(): void
    {
        Http::fake([self::URL => Http::response($this->sse([$this->completed([])]))]);

        $this->adapter()->chat($this->chatRequest(withTool: true, webSearch: true));
        $sent = $this->sent();

        $this->assertSame('Bearer access-1', $sent->header('Authorization')[0]);
        $this->assertFalse($sent['store']);
        $this->assertTrue($sent['stream']);
        $this->assertSame('You are MinePilot.', $sent['instructions']);
        foreach (['max_output_tokens', 'temperature', 'top_p', 'user', 'previous_response_id', 'metadata'] as $forbidden) {
            $this->assertArrayNotHasKey($forbidden, $sent->data());
        }
        $this->assertSame(['namespace'], array_column($sent['tools'], 'type')); // the plan API wants grouped tools
        $this->assertSame(['function'], array_unique(array_column($sent['tools'][0]['tools'], 'type'))); // no web search, file search, MCP, ...
        $this->assertNotContains('system', array_column($sent['input'], 'role'));
    }

    public function test_maps_tool_calls_and_falls_back_to_streamed_items(): void
    {
        Http::fake([self::URL => Http::response($this->sse([
            ['type' => 'response.output_item.done', 'item' => ['type' => 'function_call', 'call_id' => 'call_9', 'name' => 'read_file', 'arguments' => '{"path":"a"}']],
            $this->completed([]),
        ]))]);

        $response = $this->adapter()->chat($this->chatRequest(withTool: true));

        $this->assertSame(StopReason::TOOL_USE, $response->stopReason);
        $this->assertSame('call_9', $response->toolCalls[0]->id);
    }

    public function test_earlier_calls_name_the_tool_namespace(): void
    {
        Http::fake([self::URL => Http::response($this->sse([$this->completed([])]))]);

        $this->adapter()->chat($this->chatRequest([
            new Message(MessageRole::User, 'go'),
            new Message(MessageRole::Assistant, '', toolCalls: [new ToolCall('c1', 'read_file', [])]),
            new Message(MessageRole::Tool, 'out', toolCallId: 'c1'),
        ], withTool: true));
        $sent = $this->sent();

        $this->assertSame($sent['tools'][0]['name'], $sent['input'][1]['namespace']);
        $this->assertArrayNotHasKey('namespace', $sent['input'][2]);
    }

    public function test_a_stream_without_completed_is_a_failure(): void
    {
        Http::fake([self::URL => Http::response($this->sse([['type' => 'response.output_text.delta', 'delta' => 'x']]))]);

        $this->assertProviderError(ProviderError::KIND_UNAVAILABLE, fn () => $this->adapter()->chat($this->chatRequest()));
    }

    public function test_plan_limit_inside_the_stream_maps_to_plan_limit(): void
    {
        Http::fake([self::URL => Http::response($this->sse([
            ['type' => 'response.failed', 'response' => ['error' => ['code' => 'subscription_sharing_usage_limit_exceeded', 'message' => 'limit']]],
        ]))]);

        $this->assertProviderError(ProviderError::KIND_PLAN_LIMIT, fn () => $this->adapter()->chat($this->chatRequest()));
    }

    /** @return array<string, array{0: int, 1: array<string, mixed>, 2: string}> */
    public static function errorProvider(): array
    {
        return [
            'plan limit' => [429, ['error' => ['code' => 'subscription_sharing_usage_limit_exceeded', 'param' => null]], ProviderError::KIND_PLAN_LIMIT],
            'plain rate limit' => [429, ['error' => ['code' => 'rate_limit_exceeded']], ProviderError::KIND_RATE_LIMIT],
            'sign-in rejected' => [401, ['detail' => 'invalid identity'], ProviderError::KIND_REAUTH_REQUIRED],
            'invalid user' => [401, ['error' => ['code' => 'subscription_sharing_invalid_user']], ProviderError::KIND_REAUTH_REQUIRED],
            'not eligible' => [403, ['error' => ['code' => 'subscription_sharing_user_not_eligible']], ProviderError::KIND_AUTH],
            'unsupported capability' => [400, ['error' => ['code' => 'subscription_sharing_unsupported_capability', 'param' => 'tools']], ProviderError::KIND_BAD_REQUEST],
            'context too long' => [400, ['error' => ['code' => 'context_length_exceeded']], ProviderError::KIND_CONTEXT_TOO_LONG],
            'usage unavailable' => [503, ['error' => ['code' => 'subscription_sharing_usage_unavailable']], ProviderError::KIND_UNAVAILABLE],
        ];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('errorProvider')]
    public function test_maps_http_errors(int $status, array $body, string $kind): void
    {
        Http::fake([self::URL => Http::response($body, $status)]);

        $this->assertProviderError($kind, fn () => $this->adapter()->chat($this->chatRequest()));
    }

    public function test_lists_only_models_marked_for_listing(): void
    {
        Http::fake(['api.openai.com/v1/models' => Http::response(['models' => [
            ['slug' => 'gpt-6.2-sol', 'display_name' => 'GPT-6.2 Sol', 'visibility' => 'list'],
            ['slug' => 'hidden-model', 'display_name' => 'Hidden', 'visibility' => 'hide'],
        ]])]);

        $models = $this->adapter()->listModels();

        $this->assertSame(['gpt-6.2-sol'], array_map(fn ($m) => $m->id, $models));
        $this->assertFalse($this->adapter()->supportsNativeWebSearch());
    }

    public function test_a_dead_sign_in_is_reported_when_listing_models(): void
    {
        Http::fake(['api.openai.com/v1/models' => Http::response(['detail' => 'nope'], 401)]);

        $this->assertProviderError(ProviderError::KIND_REAUTH_REQUIRED, fn () => $this->adapter()->listModels());
        $this->assertFalse($this->adapter()->testConnection()->ok);
    }
}
