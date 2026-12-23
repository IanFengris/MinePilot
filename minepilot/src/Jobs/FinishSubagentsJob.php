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
use MinePilot\Agents\RunFinisher;
use MinePilot\Agents\RunGuard;
use MinePilot\Agents\RunRef;
use MinePilot\Agents\StaleAgentRun;
use MinePilot\Agents\SubagentFinisher;
use MinePilot\Agents\SubagentRunRef;
use Throwable;

/** Queued when the last subagent of a spawn call ended: delivers the merged reports and resumes the main agent. */
final class FinishSubagentsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Delivery is idempotent, but Pelican's --tries=3 would only repeat a failure. */
    public int $tries = 1;

    /** Seconds; delivery only writes the cache and queues one job. */
    public int $timeout = 60;

    /** @param list<string> $agentIds */
    public function __construct(
        public readonly int $userId,
        public readonly int $serverId,
        public readonly string $conversationId,
        public readonly string $runId,
        public readonly string $token,
        public readonly array $agentIds,
    ) {
        $this->onQueue((string) config('minepilot.queue'));
    }

    public function handle(SubagentFinisher $finisher): void
    {
        $finisher->finish(new SubagentRunRef($this->userId, $this->serverId, $this->conversationId, $this->runId), $this->token, $this->agentIds);
    }

    /** Nothing else would deliver the reports or end the run. */
    public function failed(Throwable $exception): void
    {
        // exception to plan 2.2: Laravel cannot inject into failed().
        $ref = new RunRef($this->userId, $this->serverId, $this->conversationId, $this->runId);
        if (app(RunGuard::class)->current($ref)?->runStatus->isBusy() !== true) {
            return;
        }
        try {
            app(RunFinisher::class)->failed($ref, __('minepilot::chat.errors.unexpected'));
        } catch (StaleAgentRun) {
            // Stopped, deleted or replaced meanwhile: nothing to repair.
        }
    }
}
