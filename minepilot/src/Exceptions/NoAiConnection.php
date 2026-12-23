<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** The user has no default AI connection yet, so no message can be answered. */
final class NoAiConnection extends MinePilotException
{
    public function __construct()
    {
        parent::__construct('No AI connection');
    }

    public function userMessage(): string
    {
        return __('minepilot::chat.errors.no_connection');
    }
}
