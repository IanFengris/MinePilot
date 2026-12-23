<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** SafeHttp refused a URL (private IP, bad scheme or port, too many redirects). */
final class UnsafeUrl extends MinePilotException
{
    public function __construct(string $message = 'Unsafe URL')
    {
        parent::__construct($message);
    }

    public function userMessage(): string
    {
        return __('minepilot::exceptions.unsafe_url');
    }
}
