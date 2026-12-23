<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** The user lacks an AI or native Pelican permission. */
final class AccessDenied extends MinePilotException
{
    public function __construct(public readonly ?string $permission = null)
    {
        parent::__construct('Access denied'.($permission !== null ? ': '.$permission : ''));
    }

    public function userMessage(): string
    {
        return $this->permission === null
            ? __('minepilot::exceptions.access_denied')
            : __('minepilot::exceptions.access_denied_permission', ['permission' => $this->permission]);
    }
}
