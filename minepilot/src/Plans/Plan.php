<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use Carbon\CarbonImmutable;
use MinePilot\Enums\PlanStatus;

/**
 * A proposed set of changes. Immutable; the hash binds an approval to this exact content.
 * Holds data only and never executes anything.
 */
final readonly class Plan
{
    /**
     * @param  list<PlanStep>  $steps
     * @param  list<string>  $exclusions
     * @param  list<string>  $reviewerNotes
     */
    public function __construct(
        public string $id,
        public string $title,
        public array $steps,
        public array $exclusions,
        public PlanStatus $status,
        public string $hash,
        public array $reviewerNotes,
        public int $createdBy,
        public CarbonImmutable $createdAt,
        public ?string $executionId = null,
    ) {
    }

    public function withStatus(PlanStatus $status): self
    {
        return $this->copy(status: $status);
    }

    public function withHash(string $hash): self
    {
        return $this->copy(hash: $hash);
    }

    /** @param list<PlanStep> $steps */
    public function withSteps(array $steps): self
    {
        return $this->copy(steps: $steps);
    }

    /** @param list<string> $notes */
    public function withReviewerNotes(array $notes): self
    {
        return $this->copy(reviewerNotes: $notes);
    }

    public function withExecutionId(?string $executionId): self
    {
        return $this->copy(executionId: $executionId, clearExecutionId: $executionId === null);
    }

    /**
     * @param  list<PlanStep>|null  $steps
     * @param  list<string>|null  $reviewerNotes
     */
    private function copy(
        ?array $steps = null,
        ?PlanStatus $status = null,
        ?string $hash = null,
        ?array $reviewerNotes = null,
        ?string $executionId = null,
        bool $clearExecutionId = false,
    ): self {
        return new self(
            $this->id,
            $this->title,
            $steps ?? $this->steps,
            $this->exclusions,
            $status ?? $this->status,
            $hash ?? $this->hash,
            $reviewerNotes ?? $this->reviewerNotes,
            $this->createdBy,
            $this->createdAt,
            $clearExecutionId ? null : ($executionId ?? $this->executionId),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'steps' => array_map(static fn (PlanStep $s): array => $s->toArray(), $this->steps),
            'exclusions' => $this->exclusions,
            'status' => $this->status->value,
            'hash' => $this->hash,
            'reviewer_notes' => $this->reviewerNotes,
            'created_by' => $this->createdBy,
            'created_at' => $this->createdAt->toIso8601String(),
            'execution_id' => $this->executionId,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['id'],
            (string) $data['title'],
            array_values(array_map(
                static fn (array $s): PlanStep => PlanStep::fromArray($s),
                (array) ($data['steps'] ?? []),
            )),
            array_values(array_map('strval', (array) ($data['exclusions'] ?? []))),
            PlanStatus::from((string) $data['status']),
            (string) ($data['hash'] ?? ''),
            array_values(array_map('strval', (array) ($data['reviewer_notes'] ?? []))),
            (int) $data['created_by'],
            CarbonImmutable::parse((string) $data['created_at']),
            isset($data['execution_id']) ? (string) $data['execution_id'] : null,
        );
    }
}
