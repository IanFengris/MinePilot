<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** The approved hash no longer matches the plan's current content. */
final class PlanHashMismatch extends MinePilotException
{
    public function __construct()
    {
        parent::__construct('Plan hash mismatch');
    }

    public function userMessage(): string
    {
        return __('minepilot::exceptions.plan_hash_mismatch');
    }
}
