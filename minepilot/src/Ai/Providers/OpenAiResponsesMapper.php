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
 * Maps MinePilot requests/responses to and from the OpenAI Responses API shape. Shared by
 * OpenAiAdapter and ChatGptPlanAdapter. Pure mapping: it sends nothing and logs nothing.
 */
final class OpenAiResponsesMapper
{
    private const WEB_SEARCH_TOOL = 'web_search';
    private const INCOMPLETE_MAX_TOKENS = 'max_output_tokens';

    public function __construct(private readonly ProviderErrorMapper $errors)
    {
    }

    /**
     * The request body. The ChatGPT plan rejects max_output_tokens (and temperature, top_p, user,
     * previous_response_id, metadata), so those are only added when $withOutputLimit is true.
     *
     * @return array<string, mixed>
     */
    public function payload(ChatRequest $request, bool $withOutputLimit, bool $webSearch): array
    {
        $payload = [
            'model' => $request->model,
            // SECURITY/compat: the system prompt is "instructions"; system-role input items are rejected by the plan API.
            'instructions' => $request->systemPrompt,
            'input' => $this->input($request->messages),
            'store' => false,
        ];

        $tools = $this->tools($request->tools, $webSearch);
        if ($tools !== []) {
            $payload['tools'] = $tools;
        }
        if ($withOutputLimit) {
            $payload['max_output_tokens'] = $request->maxOutputTokens;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $response  a decoded Responses API "response" object
     *
     * @throws \MinePilot\Exceptions\ProviderError when the response carries an error
     */
    public function parse(array $response): ChatResponse
    {
        if (is_array($response['error'] ?? null)) {
            throw $this->errors->fromPayload(['error' => $response['error']]);
        }

        $text = '';
        $calls = [];
        $citations = [];
        foreach ((array) ($response['output'] ?? []) as $item) {
            $item = (array) $item;
            if (($item['type'] ?? '') === 'function_call') {
                $calls[] = new ToolCall(
                    (string) ($item['call_id'] ?? $item['id'] ?? ''),
                    (string) ($item['name'] ?? ''),
                    ToolArguments::decode($item['arguments'] ?? null),
                );
            } elseif (($item['type'] ?? '') === 'message') {
                $text .= $this->messageText($item, $citations);
            }
        }

        $usage = (array) ($response['usage'] ?? []);

        return new ChatResponse(
            $text,
            $calls,
            new Usage((int) ($usage['input_tokens'] ?? 0), (int) ($usage['output_tokens'] ?? 0)),
            $this->stopReason($response, $calls),
            array_values($citations),
        );
    }

    /**
     * @param  list<Message>  $messages
     * @return list<array<string, mixed>>
     */
    private function input(array $messages): array
    {
        $items = [];
        foreach ($messages as $message) {
            if ($message->role === MessageRole::Assistant) {
                array_push($items, ...$this->assistantItems($message));
            } elseif ($message->role === MessageRole::Tool) {
                $items[] = ['type' => 'function_call_output', 'call_id' => $message->toolCallId ?? '', 'output' => $message->text];
            } else {
                $role = $message->role === MessageRole::System ? 'developer' : 'user';
                $items[] = ['role' => $role, 'content' => $this->userContent($message)];
            }
        }

        return $items;
    }

    /** @return list<array<string, mixed>> */
    private function userContent(Message $message): array
    {
        $parts = [['type' => 'input_text', 'text' => $message->text]];
        foreach ($message->images as $image) {
            $parts[] = ['type' => 'input_image', 'image_url' => 'data:'.$image->mimeType.';base64,'.$image->base64Data];
        }

        return $parts;
    }

    /** @return list<array<string, mixed>> */
    private function assistantItems(Message $message): array
    {
        $items = [];
        if ($message->text !== '') {
            $items[] = ['role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => $message->text]]];
        }
        foreach ($message->toolCalls as $call) {
            $items[] = [
                'type' => 'function_call',
                'call_id' => $call->id,
                'name' => $call->name,
                'arguments' => ToolArguments::toJson($call->arguments),
            ];
        }

        return $items;
    }

    /**
     * @param  list<ToolDefinition>  $definitions
     * @return list<array<string, mixed>>
     */
    private function tools(array $definitions, bool $webSearch): array
    {
        $tools = array_map(static fn (ToolDefinition $tool): array => [
            'type' => 'function',
            'name' => $tool->name,
            'description' => $tool->description,
            'parameters' => $tool->jsonSchema,
        ], $definitions);

        if ($webSearch) {
            $tools[] = ['type' => self::WEB_SEARCH_TOOL];
        }

        return $tools;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, Citation>  $citations  filled by reference, keyed by url
     */
    private function messageText(array $item, array &$citations): string
    {
        $text = '';
        foreach ((array) ($item['content'] ?? []) as $part) {
            $part = (array) $part;
            $text .= (string) ($part['text'] ?? $part['refusal'] ?? '');
            foreach ((array) ($part['annotations'] ?? []) as $annotation) {
                $annotation = (array) $annotation;
                if (($annotation['type'] ?? '') === 'url_citation' && isset($annotation['url'])) {
                    $citations[(string) $annotation['url']] = new Citation((string) ($annotation['title'] ?? ''), (string) $annotation['url']);
                }
            }
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $response
     * @param  list<ToolCall>  $calls
     */
    private function stopReason(array $response, array $calls): string
    {
        $reason = ((array) ($response['incomplete_details'] ?? []))['reason'] ?? null;

        if ($reason === self::INCOMPLETE_MAX_TOKENS) {
            return StopReason::MAX_TOKENS;
        }

        return $calls !== [] ? StopReason::TOOL_USE : StopReason::END_TURN;
    }
}
