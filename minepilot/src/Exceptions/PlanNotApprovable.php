<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** The plan is in a state, mode or ownership that forbids approval. */
final class PlanNotApprovable extends MinePilotException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('Plan not approvable: '.$reason);
    }

    public function userMessage(): string
    {
        return __('minepilot::exceptions.plan_not_approvable', ['reason' => $this->reason]);
    }
}
