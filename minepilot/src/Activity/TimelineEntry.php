<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Activity;

use MinePilot\Conversation\ActivityEvent;

/** One line of the timeline: a recorded event plus the name of the agent that produced it. */
final readonly class TimelineEntry
{
    public function __construct(public ActivityEvent $event, public string $agentLabel)
    {
    }
}
