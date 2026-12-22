<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Jobs;

use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use MinePilot\Agents\SubagentLoop;
use MinePilot\Agents\SubagentRunRef;
use MinePilot\Agents\SubagentTask;
use Throwable;

/**
 * Queue entry point of one subagent. Carries (userId, serverId, conversationId, runId) like every job
 * (decision 7); SubagentLoop aborts when they no longer match the stored conversation. No logic of its own.
 */
final class RunSubagentJob implements ShouldQueue
{
    use Batchable;
    use InteractsWithQueue;
    use Queueable;

    /** Pelican's worker runs with --tries=3; a subagent must not run twice. */
    public int $tries = 1;

    /** Seconds; must cover subagent_max_steps AI round trips (config subagent_job_timeout_seconds). */
    public int $timeout;

    public function __construct(
        public readonly int $userId,
        public readonly int $serverId,
        public readonly string $conversationId,
        public readonly string $runId,
        public readonly string $token,
        public readonly SubagentTask $task,
    ) {
        $this->onQueue((string) config('minepilot.queue'));
        $this->timeout = (int) config('minepilot.subagent_job_timeout_seconds');
    }

    public function handle(SubagentLoop $loop): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $loop->run($this->ref(), $this->token, $this->task);
    }

    /** The queue killed the job (timeout or crash): close its activity event so the main agent is not left waiting. */
    public function failed(Throwable $exception): void
    {
        app(SubagentLoop::class)->abandon($this->ref(), $this->token, $this->task);
    }

    private function ref(): SubagentRunRef
    {
        return new SubagentRunRef($this->userId, $this->serverId, $this->conversationId, $this->runId);
    }
}
