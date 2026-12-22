<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Jobs;

use MinePilot\Jobs\Contracts\ResumesAgent;

/** Placeholder binding until MC-12 provides the real implementation: does nothing. */
final class NullResumesAgent implements ResumesAgent
{
    public function resume(int $userId, int $serverId, string $conversationId, string $runId): void
    {
    }
}
