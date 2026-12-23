<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Server;

use MinePilot\Exceptions\MinePilotException;

/** The user told the AI not to touch this path (an exclusion of the conversation). Never overridden by a grant. */
final class PathExcluded extends MinePilotException
{
    public function __construct(public readonly string $path)
    {
        parent::__construct('Path excluded');
    }

    public function userMessage(): string
    {
        return __('minepilot::exclusions.excluded', ['path' => $this->path]);
    }
}
