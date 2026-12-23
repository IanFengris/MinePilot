<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Activity;

use MinePilot\Conversation\ActivityEvent;
use MinePilot\Conversation\ConversationState;

/** Every recorded event in the order it started (events that started together keep their recorded order). */
final class ActivityTimeline
{
    public function __construct(private readonly AgentLabels $labels)
    {
    }

    /** @return list<TimelineEntry> */
    public function build(ConversationState $state): array
    {
        $events = $state->activity;
        usort($events, static fn (ActivityEvent $a, ActivityEvent $b): int => $a->startedAt <=> $b->startedAt);

        $labels = $this->labels->forState($state);

        return array_map(
            fn (ActivityEvent $event): TimelineEntry => new TimelineEntry($event, $this->labels->resolve($labels, $event->agentId)),
            $events,
        );
    }
}
