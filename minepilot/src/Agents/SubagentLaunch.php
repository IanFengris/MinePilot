<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

/** What SubagentRunner::start() created: the batch token and the agent ids, in task order. */
final readonly class SubagentLaunch
{
    /** @param list<string> $agentIds */
    public function __construct(public string $token, public array $agentIds)
    {
    }
}
