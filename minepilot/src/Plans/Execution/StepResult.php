<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\Execution;

/** How one step ended when it did not throw. */
enum StepResult: string
{
    case Applied = 'applied';
    /** A ChangeRecord with status applied already existed (idempotent re-run). */
    case Skipped = 'skipped';
    /** The step ran but its result could not be confirmed; the plan stops. */
    case Unverified = 'unverified';
}
