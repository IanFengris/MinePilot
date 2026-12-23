<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Jobs\Contracts;

/**
 * Lets the agent loop continue after a plan was executed, so the AI can comment on the result.
 * Implemented by MC-12 (it dispatches RunAgentStepJob). The executor depends only on this interface.
 */
interface ResumesAgent
{
    /** Queues the next agent step for this exact conversation and run. Must not run the agent inline. */
    public function resume(int $userId, int $serverId, string $conversationId, string $runId): void;
}
