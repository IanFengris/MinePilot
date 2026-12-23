<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** A plan step did not succeed. The detail comes from a handler or a lang key, never from file contents. */
final class StepFailed extends MinePilotException
{
    public function __construct(public readonly string $detail)
    {
        parent::__construct('Step failed');
    }

    public function userMessage(): string
    {
        return __('minepilot::history.errors.step_failed', ['detail' => $this->detail]);
    }
}
