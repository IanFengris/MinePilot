<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents\Contracts;

use MinePilot\Agents\StepOutcome;

/**
 * Runs exactly one AI round trip of one subagent. Implemented by OrchestratorSubagentStepper (production)
 * and by a scripted fake in tests. Never loops by itself.
 */
interface SubagentStepper
{
    public function step(int $userId, int $serverId, string $conversationId, string $runId, string $agentId): StepOutcome;
}
