<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Contracts;

use MinePilot\Conversation\ActivityEvent;
use MinePilot\Tools\ToolContext;

/**
 * Where finished tool-call events go. MC-18 binds an implementation that writes them into the
 * conversation through ActivityRecorder; until then nothing is bound and ToolActivity records nothing.
 */
interface ActivitySink
{
    /** The event is already redacted and truncated. */
    public function record(ToolContext $context, ActivityEvent $event): void;
}
