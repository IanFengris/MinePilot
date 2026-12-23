<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Carbon\CarbonImmutable;
use MinePilot\Conversation\ActivityEvent;
use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;

function activityState(): ConversationState
{
    return ConversationState::create(1, 2, CarbonImmutable::parse('2026-03-04T10:00:00Z'));
}

/** Builds an event `$offset` seconds after 10:00:00; `$seconds` null = still running. */
function activityEvent(
    string $id,
    string $agent = 'main',
    ActivityType $type = ActivityType::ToolCall,
    ActivityStatus $status = ActivityStatus::Completed,
    int $offset = 0,
    ?int $seconds = 1,
    ?string $parent = null,
    ?string $input = null,
    string $title = 'Event',
): ActivityEvent {
    $start = CarbonImmutable::parse('2026-03-04T10:00:00Z')->addSeconds($offset);

    return new ActivityEvent($id, $agent, $parent, $type, $title, $status, $start, $seconds === null ? null : $start->addSeconds($seconds), $input);
}
