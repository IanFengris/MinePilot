<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** A path escaped the container root or hit a denied pattern. */
final class PathNotAllowed extends MinePilotException
{
    public function __construct(public readonly string $path)
    {
        parent::__construct('Path not allowed');
    }

    public function userMessage(): string
    {
        return __('minepilot::exceptions.path_not_allowed', ['path' => e($this->path)]);
    }
}
