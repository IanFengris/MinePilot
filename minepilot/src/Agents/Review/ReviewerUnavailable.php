<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents\Review;

use MinePilot\Exceptions\MinePilotException;

/** The reviewer cannot run (for example the user has no default AI connection). */
final class ReviewerUnavailable extends MinePilotException
{
    public function userMessage(): string
    {
        return __('minepilot::review.unavailable');
    }
}
