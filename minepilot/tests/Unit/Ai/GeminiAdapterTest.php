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
use MinePilot\Ai\Providers\GeminiAdapter;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\ProviderType;
use MinePilot\Exceptions\ProviderError;
use PHPUnit\Framework\Attributes\DataProvider;

final class GeminiAdapterTest extends AdapterTestCase
{
    private const URL = 'generativelanguage.googleapis.com/v1beta/models/test-model:generateContent';

    private function adapter(): GeminiAdapter
    {
        return new GeminiAdapter($this->connection(ProviderType::Gemini), $this->deps());
    }

    public function test_returns_text_usage_and_grounding_citations(): void
    {
        Http::fake([self::URL => Http::response([
            'candidates' => [[
                'content' => ['parts' => [['text' => 'thinking', 'thought' => true], ['text' => 'Answer']]],
                'finishReason' => 'STOP',
                'groundingMetadata' => ['groundingChunks' => [['web' => ['uri' => 'https://example.com', 'title' => 'Ex']]]],
            ]],
            'usageMetadata' => ['promptTokenCount' => 9, 'candidatesTokenCount' => 4, 'thoughtsTokenCount' => 2],
        ])]);

        $response = $this->adapter()->chat($this->chatRequest());

        $this->assertSame('Answer', $response->text);
        $this->assertSame([9, 6], [$response->usage->inputTokens, $response->usage->outputTokens]);
        $this->assertSame('https://example.com', $response->citations[0]->url);
    }

    public function test_sends_key_header_and_tool_declarations(): void
    {
        Http::fake([self::URL => Http::response(['candidates' => [['content' => ['parts' => []]]]])]);

        $this->adapter()->chat($this->chatRequest(withTool: true, webSearch: true));
        $sent = $this->sent();

        $this->assertSame('test-key', $sent->header('x-goog-api-key')[0]);
        $this->assertSame('You are MinePilot.', $sent['systemInstruction']['parts'][0]['text']);
        $this->assertSame(1024, $sent['generationConfig']['maxOutputTokens']);
        $this->assertSame('read_file', $sent['tools'][0]['functionDeclarations'][0]['name']);
        $this->assertArrayHasKey('googleSearch', $sent['tools'][1]);
    }

    public function test_maps_function_calls_and_round_trips_the_thought_signature(): void
    {
        Http::fake([self::URL => Http::response(['candidates' => [['content' => ['parts' => [
            ['functionCall' => ['name' => 'read_file', 'args' => ['path' => 'a']], 'thoughtSignature' => 'SIG'],
        ]]]]])]);

        $response = $this->adapter()->chat($this->chatRequest(withTool: true));
        $call = $response->toolCalls[0];

        $this->assertSame(StopReason::TOOL_USE, $response->stopReason);
        $this->assertSame('gemini_call_0|SIG', $call->id);

        $this->adapter()->chat($this->chatRequest([
            new Message(MessageRole::User, 'go'),
            new Message(MessageRole::Assistant, '', toolCalls: [new ToolCall($call->id, 'read_file', ['path' => 'a'])]),
            new Message(MessageRole::Tool, 'content', toolCallId: $call->id),
        ]));
        $contents = $this->sent(1)['contents'];

        $this->assertSame('SIG', $contents[1]['parts'][0]['thoughtSignature']);
        $this->assertSame('read_file', $contents[2]['parts'][0]['functionResponse']['name']);
    }

    public function test_blocked_answer_is_a_bad_request(): void
    {
        Http::fake([self::URL => Http::response(['candidates' => [['finishReason' => 'SAFETY']]])]);

        $this->assertProviderError(ProviderError::KIND_BAD_REQUEST, fn () => $this->adapter()->chat($this->chatRequest()));
    }

    /** @return array<string, array{0: int, 1: array<string, mixed>, 2: string}> */
    public static function errorProvider(): array
    {
        return [
            'auth (bad key is a 400)' => [400, ['error' => ['code' => 400, 'message' => 'API key not valid. Please pass a valid API key.', 'status' => 'INVALID_ARGUMENT']], ProviderError::KIND_AUTH],
            'auth (403)' => [403, ['error' => ['code' => 403, 'message' => 'denied', 'status' => 'PERMISSION_DENIED']], ProviderError::KIND_AUTH],
            'rate limit' => [429, ['error' => ['code' => 429, 'message' => 'quota', 'status' => 'RESOURCE_EXHAUSTED']], ProviderError::KIND_RATE_LIMIT],
            'context too long' => [400, ['error' => ['code' => 400, 'message' => 'The input token count exceeds the maximum number of tokens allowed', 'status' => 'INVALID_ARGUMENT']], ProviderError::KIND_CONTEXT_TOO_LONG],
            'bad request' => [400, ['error' => ['code' => 400, 'message' => 'Invalid JSON payload', 'status' => 'INVALID_ARGUMENT']], ProviderError::KIND_BAD_REQUEST],
            'unavailable' => [503, ['error' => ['code' => 503, 'message' => 'overloaded', 'status' => 'UNAVAILABLE']], ProviderError::KIND_UNAVAILABLE],
        ];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('errorProvider')]
    public function test_maps_errors(int $status, array $body, string $kind): void
    {
        Http::fake([self::URL => Http::response($body, $status)]);

        $this->assertProviderError($kind, fn () => $this->adapter()->chat($this->chatRequest()));
    }

    public function test_lists_only_models_that_can_generate_content_with_live_limits(): void
    {
        Http::fake(['generativelanguage.googleapis.com/v1beta/models*' => Http::response(['models' => [
            ['name' => 'models/gemini-3.8-flash', 'displayName' => 'Gemini 3.8 Flash', 'inputTokenLimit' => 777000, 'supportedGenerationMethods' => ['generateContent']],
            ['name' => 'models/text-embedding-9', 'supportedGenerationMethods' => ['embedContent']],
        ]])]);

        $models = $this->adapter()->listModels();

        $this->assertCount(1, $models);
        $this->assertSame('gemini-3.8-flash', $models[0]->id);
        $this->assertSame(777000, $models[0]->contextWindow);
    }
}
