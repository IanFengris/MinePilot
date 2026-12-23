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
use stdClass;

/**
 * Maps MinePilot requests/responses to and from the Gemini generateContent shape.
 * Pure mapping: it sends nothing and logs nothing.
 *
 * Gemini 3 models require the "thoughtSignature" of a function call to be sent back with it. The
 * frozen ToolCall DTO has no field for it, so it travels inside the call id as "<id>|<signature>".
 */
final class GeminiContentMapper
{
    /** Separates the call id from the thought signature inside ToolCall::$id. */
    private const SIGNATURE_SEPARATOR = '|';

    private const FINISH_MAX_TOKENS = 'MAX_TOKENS';

    /** Finish reasons that mean "no usable answer was produced". */
    private const BLOCKED_REASONS = ['SAFETY', 'RECITATION', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII'];

    /** @return array<string, mixed> */
    public function payload(ChatRequest $request): array
    {
        $payload = [
            'systemInstruction' => ['parts' => [['text' => $request->systemPrompt]]],
            'contents' => $this->contents($request->messages),
            'generationConfig' => ['maxOutputTokens' => $request->maxOutputTokens],
        ];

        $tools = [];
        if ($request->tools !== []) {
            // parametersJsonSchema accepts a full JSON schema (the older "parameters" is an OpenAPI subset).
            $tools[] = ['functionDeclarations' => array_map(static fn (ToolDefinition $tool): array => [
                'name' => $tool->name,
                'description' => $tool->description,
                'parametersJsonSchema' => $tool->jsonSchema,
            ], $request->tools)];
        }
        if ($request->nativeWebSearch) {
            $tools[] = ['googleSearch' => new stdClass()];
        }
        if ($tools !== []) {
            $payload['tools'] = $tools;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $response
     *
     * @throws ProviderError when Gemini blocked the prompt or the answer
     */
    public function parse(array $response): ChatResponse
    {
        $candidate = (array) (((array) ($response['candidates'] ?? []))[0] ?? []);
        $finish = (string) ($candidate['finishReason'] ?? '');
        if (isset(((array) ($response['promptFeedback'] ?? []))['blockReason']) || in_array($finish, self::BLOCKED_REASONS, true)) {
            throw new ProviderError(ProviderError::KIND_BAD_REQUEST, 'Gemini blocked the request or the answer');
        }

        $text = '';
        $calls = [];
        foreach ((array) (((array) ($candidate['content'] ?? []))['parts'] ?? []) as $part) {
            $part = (array) $part;
            if (isset($part['functionCall'])) {
                $calls[] = $this->toolCall((array) $part['functionCall'], $part['thoughtSignature'] ?? null, count($calls));
            } elseif (isset($part['text']) && empty($part['thought'])) { // skip thought summaries
                $text .= (string) $part['text'];
            }
        }

        $usage = (array) ($response['usageMetadata'] ?? []);
        $output = (int) ($usage['candidatesTokenCount'] ?? 0) + (int) ($usage['thoughtsTokenCount'] ?? 0);

        return new ChatResponse($text, $calls, new Usage((int) ($usage['promptTokenCount'] ?? 0), $output), $this->stopReason($calls, $finish), $this->citations($candidate));
    }

    /**
     * @param  list<Message>  $messages
     * @return list<array<string, mixed>>
     */
    private function contents(array $messages): array
    {
        $contents = [];
        $names = []; // call id => function name, because a tool result must name its function
        foreach ($messages as $message) {
            if ($message->role === MessageRole::Assistant) {
                foreach ($message->toolCalls as $call) {
                    $names[$call->id] = $call->name;
                }
                $parts = $this->assistantParts($message);
                $role = 'model';
            } elseif ($message->role === MessageRole::Tool) {
                $id = $message->toolCallId ?? '';
                $parts = [['functionResponse' => ['name' => $names[$id] ?? '', 'response' => ['result' => $message->text]]]];
                $role = 'user';
            } else {
                $parts = $this->userParts($message);
                $role = 'user';
            }
            if ($parts === []) {
                continue;
            }
            // Parallel tool results must arrive together in one turn, so same-role neighbours are merged.
            $last = array_key_last($contents);
            if ($last !== null && $contents[$last]['role'] === $role) {
                $contents[$last]['parts'] = array_merge($contents[$last]['parts'], $parts);
            } else {
                $contents[] = ['role' => $role, 'parts' => $parts];
            }
        }

        return $contents;
    }

    /** @return list<array<string, mixed>> */
    private function userParts(Message $message): array
    {
        $parts = $message->text !== '' ? [['text' => $message->text]] : [];
        foreach ($message->images as $image) {
            $parts[] = ['inlineData' => ['mimeType' => $image->mimeType, 'data' => $image->base64Data]];
        }

        return $parts;
    }

    /** @return list<array<string, mixed>> */
    private function assistantParts(Message $message): array
    {
        $parts = $message->text !== '' ? [['text' => $message->text]] : [];
        foreach ($message->toolCalls as $call) {
            [$id, $signature] = array_pad(explode(self::SIGNATURE_SEPARATOR, $call->id, 2), 2, null);
            $part = ['functionCall' => ['name' => $call->name, 'args' => ToolArguments::asObject($call->arguments)]];
            if ($signature !== null) {
                $part['thoughtSignature'] = $signature;
            }
            $parts[] = $part;
        }

        return $parts;
    }

    /** @param array<string, mixed> $call */
    private function toolCall(array $call, mixed $signature, int $index): ToolCall
    {
        $id = (string) ($call['id'] ?? 'gemini_call_'.$index);
        if (is_string($signature) && $signature !== '') {
            $id .= self::SIGNATURE_SEPARATOR.$signature;
        }

        return new ToolCall($id, (string) ($call['name'] ?? ''), ToolArguments::decode($call['args'] ?? null));
    }

    /**
     * @param  array<string, mixed>  $candidate
     * @return list<Citation>
     */
    private function citations(array $candidate): array
    {
        $citations = [];
        foreach ((array) (((array) ($candidate['groundingMetadata'] ?? []))['groundingChunks'] ?? []) as $chunk) {
            $web = (array) (((array) $chunk)['web'] ?? []);
            if (isset($web['uri'])) {
                $citations[(string) $web['uri']] = new Citation((string) ($web['title'] ?? ''), (string) $web['uri']);
            }
        }

        return array_values($citations);
    }

    /** @param list<ToolCall> $calls */
    private function stopReason(array $calls, string $finish): string
    {
        return match (true) {
            $finish === self::FINISH_MAX_TOKENS => StopReason::MAX_TOKENS,
            $calls !== [] => StopReason::TOOL_USE,
            default => StopReason::END_TURN,
        };
    }
}
