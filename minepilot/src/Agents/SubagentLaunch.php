<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use MinePilot\Jobs\RunSubagentJob;

/**
 * What SubagentRunner::start() prepared: the token, the agent ids in task order and the jobs that are
 * NOT queued yet. They are queued by SubagentRunner::dispatch() after the events and the placeholder were saved.
 */
final readonly class SubagentLaunch
{
    /**
     * @param  list<string>  $agentIds
     * @param  list<RunSubagentJob>  $jobs
     */
    public function __construct(public SubagentRunRef $ref, public string $token, public array $agentIds, public array $jobs)
    {
    }
}
