<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use MinePilot\Plans\Execution\ExecutionRequest;
use MinePilot\Plans\PlanExecutor;

/**
 * Queue entry point for executing one approved plan. Carries every id of the run; PlanExecutor aborts when
 * the stored conversation, run, plan status, hash or execution id no longer match (decisions 7 and 8).
 * Contains no logic of its own.
 */
final class ExecutePlanJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Pelican's worker runs with --tries=3; a plan must never be applied twice. */
    public int $tries = 1;

    /** Seconds; must cover the longest backup wait plus all steps (config executor_lock_seconds). */
    public int $timeout;

    public function __construct(
        public readonly int $userId,
        public readonly int $serverId,
        public readonly string $conversationId,
        public readonly string $runId,
        public readonly string $planId,
        public readonly string $planHash,
        public readonly string $executionId,
    ) {
        $this->onQueue((string) config('minepilot.queue'));
        $this->timeout = (int) config('minepilot.executor_lock_seconds');
    }

    public function handle(PlanExecutor $executor): void
    {
        $executor->execute(new ExecutionRequest(
            $this->userId,
            $this->serverId,
            $this->conversationId,
            $this->runId,
            $this->planId,
            $this->planHash,
            $this->executionId,
        ));
    }
}
