<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** The panel's cache refused a write, so the change was not saved. */
final class StorageFailed extends MinePilotException
{
    public function userMessage(): string
    {
        return __('minepilot::exceptions.storage_failed');
    }
}
