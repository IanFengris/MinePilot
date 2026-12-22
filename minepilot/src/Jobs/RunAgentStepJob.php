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
use MinePilot\Agents\AgentOrchestrator;
use MinePilot\Agents\AgentStepDispatcher;
use MinePilot\Agents\RunFinisher;
use MinePilot\Agents\RunRef;
use MinePilot\Agents\StaleAgentRun;
use MinePilot\Agents\StepClaims;
use MinePilot\Agents\StepOutcome;
use MinePilot\Enums\AgentRole;
use Throwable;

/**
 * One AI round trip of the main agent (plan 3.2 step 2). It carries user, server, conversation id, run id and
 * the step number it was queued for; the orchestrator and every write abort when they no longer match the
 * stored conversation (decision 7), so a late job never touches a newer conversation or run. Queues the next
 * step itself after a Continue. A provider error is never retried: tries is 1.
 */
final class RunAgentStepJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Pelican's worker runs with --tries=3; a retried step would pay the provider twice. */
    public int $tries = 1;

    /** Seconds one step may run (config agent_step_timeout_seconds). */
    public int $timeout;

    public function __construct(
        public readonly int $userId,
        public readonly int $serverId,
        public readonly string $conversationId,
        public readonly string $runId,
        public readonly string $agentId = RunRef::MAIN,
        public readonly int $stepNumber = 0,
    ) {
        $this->onQueue((string) config('minepilot.queue'));
        $this->timeout = (int) config('minepilot.agent_step_timeout_seconds');
    }

    public function handle(StepClaims $claims, AgentOrchestrator $orchestrator, AgentStepDispatcher $dispatcher): void
    {
        $ref = $this->ref();
        if (! $claims->claim($ref, $this->stepNumber)) {
            return; // stale, duplicate or not running any more
        }

        $outcome = $orchestrator->step($this->userId, $this->serverId, $this->conversationId, $this->runId, $this->agentId, AgentRole::Main);

        if ($outcome === StepOutcome::Continue) {
            $dispatcher->next($ref);
        }
    }

    /** The queue killed the job (timeout, crash): the run must not stay "running" for ever. */
    public function failed(Throwable $exception): void
    {
        try {
            app(RunFinisher::class)->failed($this->ref(), __('minepilot::chat.errors.unexpected'));
        } catch (StaleAgentRun) {
            // Stopped, deleted or replaced meanwhile: nothing to repair.
        }
    }

    private function ref(): RunRef
    {
        return new RunRef($this->userId, $this->serverId, $this->conversationId, $this->runId, $this->agentId);
    }
}
