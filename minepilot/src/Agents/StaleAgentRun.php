<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use RuntimeException;

/**
 * Thrown inside a ConversationStore mutator, or by RunGuard, when a job's conversation id or run id no
 * longer matches the stored conversation (decision 7). Throwing aborts the update before anything is saved,
 * so a late job never recreates or changes a newer conversation. It never leaves AgentOrchestrator.
 */
final class StaleAgentRun extends RuntimeException
{
}
