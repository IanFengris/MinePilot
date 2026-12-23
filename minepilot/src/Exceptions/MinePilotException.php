<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

use RuntimeException;

/**
 * Base class for every domain error MinePilot throws on purpose.
 * Never put secrets, file contents or provider payloads in the message or userMessage().
 */
abstract class MinePilotException extends RuntimeException
{
    /** Friendly, translated text that is safe to show to the user. */
    public function userMessage(): string
    {
        return __('minepilot::exceptions.generic');
    }
}
