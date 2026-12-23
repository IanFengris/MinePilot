<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use MinePilot\Agents\Contracts\SubagentStepper;
use MinePilot\Enums\AgentRole;

/** Production SubagentStepper: one AgentOrchestrator step with the Subagent role (read tools only). */
final class OrchestratorSubagentStepper implements SubagentStepper
{
    public function __construct(private readonly AgentOrchestrator $orchestrator)
    {
    }

    public function step(int $userId, int $serverId, string $conversationId, string $runId, string $agentId): StepOutcome
    {
        return $this->orchestrator->step($userId, $serverId, $conversationId, $runId, $agentId, AgentRole::Subagent);
    }
}
