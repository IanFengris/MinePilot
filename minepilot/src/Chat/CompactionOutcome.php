<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Chat;

/** What "Compact now" did, so the UI can say it. */
enum CompactionOutcome: string
{
    case Compacted = 'compacted';
    case NothingToDo = 'nothing_to_do';
    case Failed = 'failed';
}
