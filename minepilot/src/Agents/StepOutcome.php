<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

/** What one agent step ended with. The step job reads it to decide whether to queue the next step. */
enum StepOutcome: string
{
    /** The AI used tools and needs another round trip: queue the next step. */
    case Continue = 'continue';

    /** Nothing may run now: the user must answer, or a background batch will resume the agent. */
    case Waiting = 'waiting';

    /** The agent finished its turn (or a subagent finished its report). */
    case Done = 'done';

    /** The user pressed Stop, or the run is no longer current. */
    case Stopped = 'stopped';

    /** The step failed; the error is already written into the conversation. */
    case Failed = 'failed';
}
