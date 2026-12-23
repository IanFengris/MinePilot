<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Activity;

/** Everything the dashboard shows that comes from the conversation state alone (no server access). */
final readonly class ActivityView
{
    /**
     * @param  list<AgentNode>  $agents
     * @param  list<TimelineEntry>  $timeline
     * @param  list<DecisionItem>  $decisions
     * @param  list<FileAccess>  $files
     */
    public function __construct(
        public array $agents,
        public array $timeline,
        public array $decisions,
        public array $files,
        public TokenUsageReport $usage,
    ) {
    }
}
