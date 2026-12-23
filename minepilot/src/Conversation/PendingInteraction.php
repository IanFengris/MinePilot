<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation;

use Carbon\CarbonImmutable;
use MinePilot\Enums\PendingType;

/** Something only the user can answer: a read request, a plan or a mode switch. */
final readonly class PendingInteraction
{
    /** @param array<string, mixed> $payload e.g. paths+reason, plan id, or target mode */
    public function __construct(
        public string $id,
        public PendingType $type,
        public array $payload,
        public CarbonImmutable $createdAt,
        public ?string $toolCallId = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'payload' => $this->payload,
            'created_at' => $this->createdAt->toIso8601String(),
            'tool_call_id' => $this->toolCallId,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['id'],
            PendingType::from((string) $data['type']),
            (array) ($data['payload'] ?? []),
            CarbonImmutable::parse((string) $data['created_at']),
            isset($data['tool_call_id']) ? (string) $data['tool_call_id'] : null,
        );
    }
}
