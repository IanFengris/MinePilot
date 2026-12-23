<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** A snapshot or full backup could not be made; the step must not run. */
final class BackupFailed extends MinePilotException
{
    public function __construct(string $message = 'Backup failed')
    {
        parent::__construct($message);
    }

    public function userMessage(): string
    {
        return __('minepilot::exceptions.backup_failed');
    }
}
