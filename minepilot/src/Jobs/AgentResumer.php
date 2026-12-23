<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Jobs;

use MinePilot\Agents\AgentStepDispatcher;
use MinePilot\Agents\RunGuard;
use MinePilot\Agents\RunRef;
use MinePilot\Agents\StaleAgentRun;
use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\RunStatus;
use MinePilot\Jobs\Contracts\ResumesAgent;

/**
 * Real ResumesAgent: after a plan was executed or the subagents finished, it puts the run back to "running"
 * and queues the next agent step. Does nothing when the conversation or run changed or the run waits for
 * the user; after a Stop the step only closes the run. Never runs the agent inline.
 */
final class AgentResumer implements ResumesAgent
{
    public function __construct(private readonly RunGuard $guard, private readonly AgentStepDispatcher $dispatcher)
    {
    }

    public function resume(int $userId, int $serverId, string $conversationId, string $runId): void
    {
        $ref = new RunRef($userId, $serverId, $conversationId, $runId);
        $state = $this->guard->current($ref);
        if ($state?->runStatus === RunStatus::Idle) {
            try {
                $state = $this->guard->mutate($ref, static function (ConversationState $state): void {
                    if ($state->cancelRequested || $state->runStatus !== RunStatus::Idle) {
                        throw new StaleAgentRun();
                    }
                    $state->runStatus = RunStatus::Running;
                });
            } catch (StaleAgentRun) {
                return;
            }
        }
        // "Cancelling": Stop landed a moment ago and no job is left; the queued step only closes the run.
        if ($state === null || ! in_array($state->runStatus, [RunStatus::Running, RunStatus::Cancelling], true)) {
            return;
        }

        $this->dispatcher->dispatchFor($state);
    }
}
