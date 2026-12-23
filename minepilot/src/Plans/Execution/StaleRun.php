<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\Execution;

use RuntimeException;

/**
 * Thrown inside a ConversationStore mutator when the run no longer matches the stored conversation.
 * Throwing aborts the update before anything is saved, so a late job changes nothing. Never leaves the executor.
 */
final class StaleRun extends RuntimeException
{
}
