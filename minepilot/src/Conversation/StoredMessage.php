<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation;

use Carbon\CarbonImmutable;
use MinePilot\Ai\Dto\Citation;
use MinePilot\Ai\Dto\Message;
use MinePilot\Ai\Dto\ToolCall;
use MinePilot\Ai\Dto\Usage;
use MinePilot\Enums\MessageRole;

/** A chat message as kept in the conversation state (already redacted). */
final readonly class StoredMessage
{
    /**
     * @param  list<ToolCall>  $toolCalls
     * @param  list<string>  $attachmentIds
     * @param  list<Citation>  $citations
     * @param  list<array<string, mixed>>  $reasoning  see ChatResponse::$reasoning
     */
    public function __construct(
        public string $id,
        public MessageRole $role,
        public string $text,
        public CarbonImmutable $createdAt,
        public array $toolCalls = [],
        public ?string $toolCallId = null,
        public string $agentId = 'main',
        public ?Usage $usage = null,
        public array $attachmentIds = [],
        public array $citations = [],
        public array $reasoning = [],
        /** Rough size of the attachments, for the context meter. */
        public int $attachmentTokens = 0,
    ) {
    }

    /** Converts to the provider-facing message (images are attached by ContextBuilder). */
    public function toMessage(): Message
    {
        return new Message($this->role, $this->text, [], $this->toolCalls, $this->toolCallId);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'role' => $this->role->value,
            'text' => $this->text,
            'created_at' => $this->createdAt->toIso8601String(),
            'tool_calls' => array_map(static fn (ToolCall $c): array => $c->toArray(), $this->toolCalls),
            'tool_call_id' => $this->toolCallId,
            'agent_id' => $this->agentId,
            'usage' => $this->usage?->toArray(),
            'attachment_ids' => $this->attachmentIds,
            'citations' => array_map(static fn (Citation $c): array => $c->toArray(), $this->citations),
            'reasoning' => $this->reasoning,
            'attachment_tokens' => $this->attachmentTokens,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['id'],
            MessageRole::from((string) $data['role']),
            (string) ($data['text'] ?? ''),
            CarbonImmutable::parse((string) $data['created_at']),
            array_values(array_map(
                static fn (array $c): ToolCall => ToolCall::fromArray($c),
                (array) ($data['tool_calls'] ?? []),
            )),
            isset($data['tool_call_id']) ? (string) $data['tool_call_id'] : null,
            (string) ($data['agent_id'] ?? 'main'),
            isset($data['usage']) ? Usage::fromArray((array) $data['usage']) : null,
            array_values(array_map('strval', (array) ($data['attachment_ids'] ?? []))),
            array_values(array_map(
                static fn (array $c): Citation => Citation::fromArray($c),
                (array) ($data['citations'] ?? []),
            )),
            array_values((array) ($data['reasoning'] ?? [])),
            (int) ($data['attachment_tokens'] ?? 0),
        );
    }
}
