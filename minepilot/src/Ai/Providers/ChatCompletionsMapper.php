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

/**
 * Maps MinePilot requests/responses to and from the OpenAI-compatible chat/completions shape
 * (used for OpenRouter). Pure mapping: it sends nothing and logs nothing.
 */
final class ChatCompletionsMapper
{
    /** OpenRouter's server tool: the model searches only when it wants to (the old "web" plugin billed every request). */
    private const WEB_SEARCH_TOOL = ['type' => 'openrouter:web_search'];

    public function __construct(private readonly ProviderErrorMapper $errors)
    {
    }

    /** @return array<string, mixed> */
    public function payload(ChatRequest $request): array
    {
        $messages = [['role' => 'system', 'content' => $request->systemPrompt]];
        foreach ($request->messages as $message) {
            $messages[] = $this->message($message);
        }

        $payload = ['model' => $request->model, 'messages' => $messages, 'max_tokens' => $request->maxOutputTokens];
        if ($request->tools !== []) {
            $payload['tools'] = array_map(static fn (ToolDefinition $tool): array => [
                'type' => 'function',
                'function' => ['name' => $tool->name, 'description' => $tool->description, 'parameters' => $tool->jsonSchema],
            ], $request->tools);
        }
        if ($request->nativeWebSearch) {
            $payload['tools'][] = self::WEB_SEARCH_TOOL;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $response
     *
     * @throws \MinePilot\Exceptions\ProviderError OpenRouter may answer HTTP 200 with an "error" object
     */
    public function parse(array $response): ChatResponse
    {
        $choice = (array) (((array) ($response['choices'] ?? []))[0] ?? []);
        if (is_array($response['error'] ?? null) || is_array($choice['error'] ?? null)) {
            $error = (array) ($response['error'] ?? $choice['error']);
            throw $this->errors->fromPayload(['error' => $error], is_int($error['code'] ?? null) ? $error['code'] : 0);
        }

        $message = (array) ($choice['message'] ?? []);
        $calls = [];
        foreach ((array) ($message['tool_calls'] ?? []) as $call) {
            $call = (array) $call;
            $function = (array) ($call['function'] ?? []);
            $calls[] = new ToolCall((string) ($call['id'] ?? ''), (string) ($function['name'] ?? ''), ToolArguments::decode($function['arguments'] ?? null));
        }

        $usage = (array) ($response['usage'] ?? []);

        return new ChatResponse(
            (string) ($message['content'] ?? ''),
            $calls,
            new Usage((int) ($usage['prompt_tokens'] ?? 0), (int) ($usage['completion_tokens'] ?? 0)),
            $this->stopReason($calls, (string) ($choice['finish_reason'] ?? '')),
            $this->citations($message),
            array_values(array_filter((array) ($message['reasoning_details'] ?? []), is_array(...))),
        );
    }

    /** @return array<string, mixed> */
    private function message(Message $message): array
    {
        if ($message->role === MessageRole::Tool) {
            return ['role' => 'tool', 'tool_call_id' => $message->toolCallId ?? '', 'content' => $message->text];
        }
        if ($message->role === MessageRole::Assistant) {
            $out = ['role' => 'assistant', 'content' => $message->text === '' ? null : $message->text];
            if ($message->toolCalls !== []) {
                $out['tool_calls'] = array_map(static fn (ToolCall $call): array => [
                    'id' => $call->id,
                    'type' => 'function',
                    'function' => ['name' => $call->name, 'arguments' => ToolArguments::toJson($call->arguments)],
                ], $message->toolCalls);
            }
            if ($message->reasoning !== []) {
                $out['reasoning_details'] = $message->reasoning; // Gemini 3 refuses its own calls without the signature in here
            }

            return $out;
        }

        $role = $message->role === MessageRole::System ? 'system' : 'user';
        if ($message->images === []) {
            return ['role' => $role, 'content' => $message->text];
        }
        $parts = [['type' => 'text', 'text' => $message->text]];
        foreach ($message->images as $image) {
            $parts[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:'.$image->mimeType.';base64,'.$image->base64Data]];
        }

        return ['role' => $role, 'content' => $parts];
    }

    /**
     * @param  array<string, mixed>  $message
     * @return list<Citation>
     */
    private function citations(array $message): array
    {
        $citations = [];
        foreach ((array) ($message['annotations'] ?? []) as $annotation) {
            $citation = (array) (((array) $annotation)['url_citation'] ?? []);
            if (isset($citation['url'])) {
                $citations[(string) $citation['url']] = new Citation((string) ($citation['title'] ?? ''), (string) $citation['url']);
            }
        }

        return array_values($citations);
    }

    /** @param list<ToolCall> $calls */
    private function stopReason(array $calls, string $finish): string
    {
        return match (true) {
            $finish === 'length' => StopReason::MAX_TOKENS,
            $calls !== [] => StopReason::TOOL_USE,
            default => StopReason::END_TURN,
        };
    }
}
