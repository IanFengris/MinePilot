<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** The file's current hash differs from the one recorded in the plan preview. */
final class FileChangedSinceProposal extends MinePilotException
{
    public function __construct(public readonly string $path)
    {
        parent::__construct('File changed since proposal');
    }

    public function userMessage(): string
    {
        return __('minepilot::exceptions.file_changed_since_proposal', ['path' => e($this->path)]);
    }
}
