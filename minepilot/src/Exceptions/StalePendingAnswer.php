<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** An answer (Allow, Deny, Accept) was sent for a request that is already answered or belongs to an older conversation. */
final class StalePendingAnswer extends MinePilotException
{
    public function __construct()
    {
        parent::__construct('Stale answer');
    }

    public function userMessage(): string
    {
        return __('minepilot::chat.errors.stale_answer');
    }
}
