<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\Execution;

use MinePilot\Backups\RollbackSummary;
use MinePilot\Enums\PlanStatus;

/** Outcome of a whole plan run, used to write the summary message and the final plan status. */
final readonly class ExecutionResult
{
    public function __construct(
        public PlanStatus $status,
        public int $done,
        public int $total,
        public ?int $failedStep = null,
        public ?string $reason = null,
        public bool $unverified = false,
        public ?RollbackSummary $rollback = null,
    ) {
    }

    public static function completed(int $done, int $total): self
    {
        return new self(PlanStatus::Completed, $done, $total);
    }

    public static function cancelled(int $done, int $total): self
    {
        return new self(PlanStatus::Cancelled, $done, $total);
    }

    public static function unverified(int $done, int $total, int $step): self
    {
        return new self(PlanStatus::Failed, $done, $total, $step, null, true);
    }

    public static function failed(int $done, int $total, ?int $step, string $reason, ?RollbackSummary $rollback = null): self
    {
        return new self(PlanStatus::Failed, $done, $total, $step, $reason, false, $rollback);
    }

    public function wasCancelled(): bool
    {
        return $this->status === PlanStatus::Cancelled;
    }
}
