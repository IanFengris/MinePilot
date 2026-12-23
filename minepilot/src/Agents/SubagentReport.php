<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

/** The final result of one subagent, as the main agent will read it (text is not yet redacted or wrapped). */
final readonly class SubagentReport
{
    public function __construct(
        public string $agentId,
        public string $heading,
        public string $text,
        public bool $failed,
    ) {
    }
}
