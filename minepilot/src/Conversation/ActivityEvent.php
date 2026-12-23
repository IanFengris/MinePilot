<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation;

use Carbon\CarbonImmutable;
use MinePilot\Ai\Dto\Citation;
use MinePilot\Ai\Dto\Usage;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;

/**
 * One entry of the activity dashboard. Input and output must already be redacted and truncated.
 */
final readonly class ActivityEvent
{
    /** @param list<Citation> $citations */
    public function __construct(
        public string $id,
        public string $agentId,
        public ?string $parentAgentId,
        public ActivityType $type,
        public string $title,
        public ActivityStatus $status,
        public CarbonImmutable $startedAt,
        public ?CarbonImmutable $endedAt = null,
        public ?string $input = null,
        public ?string $output = null,
        public ?Usage $usage = null,
        public array $citations = [],
    ) {
    }

    /** Returns a finished copy of this event. */
    public function finish(
        ActivityStatus $status,
        CarbonImmutable $endedAt,
        ?string $output = null,
        ?Usage $usage = null,
    ): self {
        return new self(
            $this->id,
            $this->agentId,
            $this->parentAgentId,
            $this->type,
            $this->title,
            $status,
            $this->startedAt,
            $endedAt,
            $this->input,
            $output ?? $this->output,
            $usage ?? $this->usage,
            $this->citations,
        );
    }

    public function durationMs(): ?int
    {
        return $this->endedAt === null
            ? null
            : (int) round($this->startedAt->floatDiffInSeconds($this->endedAt, true) * 1000);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'agent_id' => $this->agentId,
            'parent_agent_id' => $this->parentAgentId,
            'type' => $this->type->value,
            'title' => $this->title,
            'status' => $this->status->value,
            'started_at' => $this->startedAt->toIso8601String(),
            'ended_at' => $this->endedAt?->toIso8601String(),
            'input' => $this->input,
            'output' => $this->output,
            'usage' => $this->usage?->toArray(),
            'citations' => array_map(static fn (Citation $c): array => $c->toArray(), $this->citations),
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['id'],
            (string) $data['agent_id'],
            isset($data['parent_agent_id']) ? (string) $data['parent_agent_id'] : null,
            ActivityType::from((string) $data['type']),
            (string) $data['title'],
            ActivityStatus::from((string) $data['status']),
            CarbonImmutable::parse((string) $data['started_at']),
            isset($data['ended_at']) ? CarbonImmutable::parse((string) $data['ended_at']) : null,
            isset($data['input']) ? (string) $data['input'] : null,
            isset($data['output']) ? (string) $data['output'] : null,
            isset($data['usage']) ? Usage::fromArray((array) $data['usage']) : null,
            array_values(array_map(
                static fn (array $c): Citation => Citation::fromArray($c),
                (array) ($data['citations'] ?? []),
            )),
        );
    }
}
