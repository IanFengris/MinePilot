<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Providers;

use MinePilot\Ai\Dto\ChatRequest;
use MinePilot\Ai\Dto\ChatResponse;
use MinePilot\Ai\Dto\Message;
use MinePilot\Ai\Dto\StopReason;
use MinePilot\Ai\Dto\ToolCall;
use MinePilot\Ai\Dto\ToolDefinition;
use MinePilot\Ai\Dto\Usage;
use MinePilot\Ai\StaticModelCatalog;
use MinePilot\Enums\MessageRole;

/**
 * Maps MinePilot requests/responses to and from Ollama's /api/chat shape.
 * Ollama tool calls have no ids, so ids are generated ("ollama_call_<n>") and the tool name is
 * looked up again when a tool result is sent back. Pure mapping: sends and logs nothing.
 */
final class OllamaChatMapper
{
    private const CALL_ID_PREFIX = 'ollama_call_';
    private const DONE_LENGTH = 'length';

    /** @return array<string, mixed> */
    public function payload(ChatRequest $request): array
    {
        $messages = [['role' => 'system', 'content' => $request->systemPrompt]];
        $names = [];
        foreach ($request->messages as $message) {
            foreach ($message->toolCalls as $call) {
                $names[$call->id] = $call->name;
            }
            $messages[] = $this->message($message, $names);
        }

        $payload = [
            'model' => $request->model,
            'messages' => $messages,
            'stream' => false,
            // Ollama truncates silently at its small default context (4096), so ask for a usable one.
            'options' => ['num_predict' => $request->maxOutputTokens, 'num_ctx' => StaticModelCatalog::DEFAULT_CONTEXT_WINDOW],
        ];
        if ($request->tools !== []) {
            $payload['tools'] = array_map(static fn (ToolDefinition $tool): array => [
                'type' => 'function',
                'function' => ['name' => $tool->name, 'description' => $tool->description, 'parameters' => $tool->jsonSchema],
            ], $request->tools);
        }

        return $payload;
    }

    /** @param array<string, mixed> $response */
    public function parse(array $response): ChatResponse
    {
        $message = (array) ($response['message'] ?? []);
        $calls = [];
        foreach ((array) ($message['tool_calls'] ?? []) as $index => $call) {
            $function = (array) (((array) $call)['function'] ?? []);
            $calls[] = new ToolCall(self::CALL_ID_PREFIX.$index, (string) ($function['name'] ?? ''), ToolArguments::decode($function['arguments'] ?? null));
        }

        $stop = match (true) {
            ($response['done_reason'] ?? '') === self::DONE_LENGTH => StopReason::MAX_TOKENS,
            $calls !== [] => StopReason::TOOL_USE,
            default => StopReason::END_TURN,
        };

        return new ChatResponse(
            (string) ($message['content'] ?? ''),
            $calls,
            new Usage((int) ($response['prompt_eval_count'] ?? 0), (int) ($response['eval_count'] ?? 0)),
            $stop,
        );
    }

    /**
     * @param  array<string, string>  $names  call id => tool name
     * @return array<string, mixed>
     */
    private function message(Message $message, array $names): array
    {
        if ($message->role === MessageRole::Tool) {
            return ['role' => 'tool', 'tool_name' => $names[$message->toolCallId ?? ''] ?? '', 'content' => $message->text];
        }
        $role = match ($message->role) {
            MessageRole::Assistant => 'assistant',
            MessageRole::System => 'system',
            default => 'user',
        };
        $out = ['role' => $role, 'content' => $message->text];
        if ($message->images !== []) {
            $out['images'] = array_map(static fn ($image): string => $image->base64Data, $message->images);
        }
        if ($message->toolCalls !== []) {
            $out['tool_calls'] = array_map(static fn (ToolCall $call): array => [
                'function' => ['name' => $call->name, 'arguments' => ToolArguments::asObject($call->arguments)],
            ], $message->toolCalls);
        }

        return $out;
    }
}
