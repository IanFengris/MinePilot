<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Providers;

use MinePilot\Ai\Dto\ChatRequest;
use MinePilot\Ai\Dto\ChatResponse;
use MinePilot\Ai\Dto\Citation;
use MinePilot\Ai\Dto\Message;
use MinePilot\Ai\Dto\StopReason;
use MinePilot\Ai\Dto\ToolCall;
use MinePilot\Ai\Dto\ToolDefinition;
use MinePilot\Ai\Dto\Usage;
use MinePilot\Enums\MessageRole;
use MinePilot\Exceptions\ProviderError;

/**
 * Maps MinePilot requests/responses to and from the Anthropic Messages API shape.
 * Pure mapping: it sends nothing and logs nothing.
 */
final class AnthropicMessageMapper
{
    /** Stop reason of a long web search turn: the same request must be sent again with the partial answer. */
    public const PAUSED = 'pause_turn';

    private const REFUSED = 'refusal';

    /** Server-side web search tool (GA version; newer dated versions exist but need no extra handling). */
    private const WEB_SEARCH_TOOL = ['type' => 'web_search_20250305', 'name' => 'web_search'];

    /** @return array<string, mixed> */
    public function payload(ChatRequest $request): array
    {
        $payload = [
            'model' => $request->model,
            'max_tokens' => $request->maxOutputTokens,
            'system' => $request->systemPrompt,
            'messages' => $this->messages($request->messages),
        ];

        $tools = array_map(static fn (ToolDefinition $tool): array => [
            'name' => $tool->name,
            'description' => $tool->description,
            'input_schema' => $tool->jsonSchema,
        ], $request->tools);
        if ($request->nativeWebSearch) {
            $tools[] = self::WEB_SEARCH_TOOL;
        }
        if ($tools !== []) {
            $payload['tools'] = $tools;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $response
     *
     * @throws ProviderError when Claude refused to answer
     */
    public function parse(array $response): ChatResponse
    {
        if (($response['stop_reason'] ?? '') === self::REFUSED) {
            throw new ProviderError(ProviderError::KIND_BAD_REQUEST, 'Claude refused to answer');
        }

        $text = '';
        $calls = [];
        $citations = [];
        foreach ((array) ($response['content'] ?? []) as $block) {
            $block = (array) $block;
            if (($block['type'] ?? '') === 'text') {
                $text .= (string) ($block['text'] ?? '');
                foreach ((array) ($block['citations'] ?? []) as $citation) {
                    $citation = (array) $citation;
                    if (isset($citation['url'])) {
                        $citations[(string) $citation['url']] = new Citation((string) ($citation['title'] ?? ''), (string) $citation['url']);
                    }
                }
            } elseif (($block['type'] ?? '') === 'tool_use') {
                $calls[] = new ToolCall((string) ($block['id'] ?? ''), (string) ($block['name'] ?? ''), ToolArguments::decode($block['input'] ?? null));
            }
        }

        $usage = (array) ($response['usage'] ?? []);
        $input = (int) ($usage['input_tokens'] ?? 0) + (int) ($usage['cache_creation_input_tokens'] ?? 0) + (int) ($usage['cache_read_input_tokens'] ?? 0);

        return new ChatResponse($text, $calls, new Usage($input, (int) ($usage['output_tokens'] ?? 0)), $this->stopReason((string) ($response['stop_reason'] ?? '')), array_values($citations));
    }

    /**
     * Anthropic wants strictly alternating roles and all tool results of one turn in a single user
     * message, so consecutive "user-side" messages are merged.
     *
     * @param  list<Message>  $messages
     * @return list<array{role: string, content: list<array<string, mixed>>}>
     */
    private function messages(array $messages): array
    {
        $out = [];
        foreach ($messages as $message) {
            $role = $message->role === MessageRole::Assistant ? 'assistant' : 'user';
            $blocks = $message->role === MessageRole::Assistant ? $this->assistantBlocks($message) : $this->userBlocks($message);
            if ($blocks === []) {
                continue;
            }
            $last = array_key_last($out);
            if ($last !== null && $out[$last]['role'] === $role) {
                $out[$last]['content'] = array_merge($out[$last]['content'], $blocks);
            } else {
                $out[] = ['role' => $role, 'content' => $blocks];
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function userBlocks(Message $message): array
    {
        if ($message->role === MessageRole::Tool) {
            return [['type' => 'tool_result', 'tool_use_id' => $message->toolCallId ?? '', 'content' => $message->text]];
        }

        $blocks = [];
        foreach ($message->images as $image) {
            $blocks[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $image->mimeType, 'data' => $image->base64Data]];
        }
        if (trim($message->text) !== '') { // empty text blocks are rejected
            $blocks[] = ['type' => 'text', 'text' => $message->text];
        }

        return $blocks;
    }

    /** @return list<array<string, mixed>> */
    private function assistantBlocks(Message $message): array
    {
        $blocks = trim($message->text) !== '' ? [['type' => 'text', 'text' => $message->text]] : [];
        foreach ($message->toolCalls as $call) {
            $blocks[] = ['type' => 'tool_use', 'id' => $call->id, 'name' => $call->name, 'input' => ToolArguments::asObject($call->arguments)];
        }

        return $blocks;
    }

    private function stopReason(string $reason): string
    {
        return match ($reason) {
            'tool_use' => StopReason::TOOL_USE,
            'max_tokens', 'model_context_window_exceeded', self::PAUSED => StopReason::MAX_TOKENS,
            default => StopReason::END_TURN,
        };
    }
}
