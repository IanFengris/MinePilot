<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Jobs;

/**
 * The timeouts of the long queue jobs, derived from config so a step is never shorter than its parts (R-3 S10):
 * one agent step can hold a compaction call, the AI call (twice as long when Claude pauses) and a reviewer call one after the other.
 */
final class JobTimeouts
{
    private function __construct()
    {
    }

    /** Seconds one main-agent step may run: config, but at least 4 AI calls plus a minute for the tools. */
    public static function agentStep(): int
    {
        return max((int) config('minepilot.agent_step_timeout_seconds'), 4 * (int) config('minepilot.ai_timeout_seconds') + 60);
    }

    /** Seconds one subagent job may run (never below one agent step). */
    public static function subagent(): int
    {
        return max((int) config('minepilot.subagent_job_timeout_seconds'), self::agentStep());
    }

    /** The longest timeout of any MinePilot job: the queue's retry_after should not be lower. */
    public static function longest(): int
    {
        return max(
            self::agentStep(),
            self::subagent(),
            (int) config('minepilot.executor_lock_seconds'),
            (int) config('minepilot.compaction_job_timeout_seconds'),
        );
    }
}
