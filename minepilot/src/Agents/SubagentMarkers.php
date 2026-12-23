<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

/**
 * The two marker lines that identify the tool message of one spawn_subagents call: "running" in the
 * placeholder the tool returns, "done" in the merged reports that replace it. Pure string builders.
 */
final class SubagentMarkers
{
    private function __construct()
    {
    }

    public static function running(string $token): string
    {
        return '[subagents:running:'.$token.']';
    }

    public static function done(string $token): string
    {
        return '[subagents:done:'.$token.']';
    }
}
