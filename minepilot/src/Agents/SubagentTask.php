<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

/** One piece of work for one subagent. Plain data, serialised into the queued job. */
final readonly class SubagentTask
{
    /** @param list<string> $pathsHint files or folders the subagent will probably need (a hint, not a grant) */
    public function __construct(
        public string $agentId,
        public string $roleLabel,
        public string $instructions,
        public array $pathsHint = [],
    ) {
    }
}
