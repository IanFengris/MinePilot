<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Activity;

use MinePilot\Enums\ActivityStatus;

/** One row of the agent tree; depth 0 is the main agent, deeper rows are its subagents. */
final readonly class AgentNode
{
    public function __construct(
        public string $agentId,
        public string $label,
        public int $depth,
        public ActivityStatus $status,
        public ?int $durationMs,
        public int $eventCount,
        public int $failedCount,
    ) {
    }
}
