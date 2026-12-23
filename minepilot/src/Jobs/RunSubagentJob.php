<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use MinePilot\Agents\SubagentCompletion;
use MinePilot\Agents\SubagentLoop;
use MinePilot\Agents\SubagentRunRef;
use MinePilot\Agents\SubagentTask;
use Throwable;

/**
 * Queue entry point of one subagent. Carries (userId, serverId, conversationId, runId) like every job
 * (decision 7); SubagentLoop aborts when they no longer match the stored conversation. Keeps a heartbeat
 * while it works and reports its end to SubagentCompletion, which finishes the spawn call.
 */
final class RunSubagentJob implements ShouldBeEncrypted, ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    /** Pelican's worker runs with --tries=3; a subagent must not run twice. */
    public int $tries = 1;

    /** Seconds; must cover subagent_max_steps AI round trips (config subagent_job_timeout_seconds). */
    public int $timeout;

    /** @param list<string> $agentIds every agent of the same spawn call */
    public function __construct(
        public readonly int $userId,
        public readonly int $serverId,
        public readonly string $conversationId,
        public readonly string $runId,
        public readonly string $token,
        public readonly SubagentTask $task,
        public readonly array $agentIds,
    ) {
        $this->onQueue((string) config('minepilot.queue'));
        $this->timeout = JobTimeouts::subagent();
    }

    public function handle(SubagentLoop $loop, SubagentCompletion $completion, JobHeartbeat $heartbeat): void
    {
        $ref = $this->ref();
        // No counter: the spawn was rolled back or expired. No claim: a copy of this job is already working.
        if (! $completion->isActive($ref, $this->token) || ! $heartbeat->claim($this->conversationId, $this->heartbeatId())) {
            return;
        }

        try {
            $loop->run($ref, $this->token, $this->task, fn () => $heartbeat->beat($this->conversationId, $this->heartbeatId()));
        } finally {
            $heartbeat->clear($this->conversationId, $this->heartbeatId());
        }

        $completion->done($ref, $this->token, $this->task->agentId, $this->agentIds);
    }

    /** The queue gave up on the job: close its activity event so the main agent is not left waiting. */
    public function failed(Throwable $exception): void
    {
        // exception to plan 2.2: Laravel cannot inject into failed().
        $heartbeat = app(JobHeartbeat::class);
        if ($heartbeat->stillRunning($exception, $this->conversationId, $this->heartbeatId())) {
            return; // only re-delivered after retry_after; the first copy is still working (R-3 B2)
        }
        $heartbeat->clear($this->conversationId, $this->heartbeatId());

        app(SubagentLoop::class)->abandon($this->ref(), $this->token, $this->task);
        app(SubagentCompletion::class)->done($this->ref(), $this->token, $this->task->agentId, $this->agentIds);
    }

    private function heartbeatId(): string
    {
        return $this->token.':'.$this->task->agentId;
    }

    private function ref(): SubagentRunRef
    {
        return new SubagentRunRef($this->userId, $this->serverId, $this->conversationId, $this->runId);
    }
}
