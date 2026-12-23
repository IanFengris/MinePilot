<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** The server is not a Minecraft server, or its egg mapping is disabled. */
final class ServerNotSupported extends MinePilotException
{
    public function __construct()
    {
        parent::__construct('Server not supported');
    }

    public function userMessage(): string
    {
        return __('minepilot::exceptions.server_not_supported');
    }
}
