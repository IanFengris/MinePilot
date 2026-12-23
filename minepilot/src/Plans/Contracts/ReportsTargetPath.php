<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\Contracts;

use MinePilot\Plans\PlanStep;

/**
 * Optional extra of a StepHandler whose target is only known after execution (content_install).
 * StepRunner stores the returned root-relative path as ChangeRecord.target_path.
 */
interface ReportsTargetPath
{
    public function targetPath(PlanStep $step, StepOutcome $outcome): ?string;
}
