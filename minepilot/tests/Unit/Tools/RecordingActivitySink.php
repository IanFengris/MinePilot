<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Tools;

use MinePilot\Conversation\ActivityEvent;
use MinePilot\Tools\Contracts\ActivitySink;
use MinePilot\Tools\ToolContext;

/** Test double: keeps every recorded event in a list. */
final class RecordingActivitySink implements ActivitySink
{
    /** @var list<ActivityEvent> */
    public array $events = [];

    public function record(ToolContext $context, ActivityEvent $event): void
    {
        $this->events[] = $event;
    }
}
