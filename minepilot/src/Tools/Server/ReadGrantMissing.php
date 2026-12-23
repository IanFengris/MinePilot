<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Server;

use MinePilot\Exceptions\MinePilotException;

/** The user has not allowed the AI to read this path in this conversation (plan R3). */
final class ReadGrantMissing extends MinePilotException
{
    public function __construct(public readonly string $path)
    {
        parent::__construct('Read grant missing');
    }

    public function userMessage(): string
    {
        return __('minepilot::tools.errors.grant_missing', ['path' => $this->path]);
    }
}
