<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** The server is suspended, installing, restoring a backup or being transferred, so nothing may change it. */
final class ServerInConflict extends MinePilotException
{
    public function __construct()
    {
        parent::__construct('Server is in a conflict state');
    }

    public function userMessage(): string
    {
        return __('minepilot::exceptions.server_conflict');
    }
}
