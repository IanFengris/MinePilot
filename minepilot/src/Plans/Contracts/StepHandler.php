<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\Contracts;

use App\Models\Server;
use App\Models\User;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\BackupKind;
use MinePilot\Enums\StepType;
use MinePilot\Plans\PlanStep;

/** Frozen contract (plan section 7). Handles one StepType from validation to verification. */
interface StepHandler
{
    public function type(): StepType;

    /** @return list<AiPermission> */
    public function requiredPermissions(PlanStep $step): array;

    /** @return list<string> paths this step touches (for PathGuard) */
    public function paths(PlanStep $step): array;

    /** Throws on bad params. */
    public function validate(PlanStep $step, Server $server): void;

    /** Diff/summary for the plan card; records the base sha256. */
    public function preview(PlanStep $step, Server $server): StepPreview;

    public function backupKind(PlanStep $step): BackupKind;

    /**
     * @param  User|null  $actor  the user who approved the plan; required only by steps that act in their name
     *                            (backup_restore). Optional so two-argument callers keep working (MC-08 interface change).
     */
    public function execute(PlanStep $step, Server $server, ?User $actor = null): StepOutcome;

    public function verify(PlanStep $step, Server $server, StepOutcome $outcome): bool;
}
