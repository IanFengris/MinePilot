<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** The file changed after MinePilot edited it; a rollback needs force to overwrite it. */
final class RollbackConflict extends MinePilotException
{
    public function __construct(public readonly string $path)
    {
        parent::__construct('File was changed after MinePilot edited it');
    }

    public function userMessage(): string
    {
        return __('minepilot::history.errors.conflict', ['path' => e($this->path)]);
    }
}
