<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Backups;

use MinePilot\Enums\BackupKind;
use MinePilot\Enums\ChangeStatus;
use MinePilot\Models\ChangeRecord;
use MinePilot\Plans\Contracts\StepHandler;
use MinePilot\Plans\PlanStep;

/**
 * Decides which protection a step gets. Backups are MANDATORY: the handler's BackupKind can only raise
 * the protection, never lower it, and no setting can switch the file snapshot off.
 * Never touches the server.
 */
final class BackupPolicy
{
    /** SECURITY: file steps always get a snapshot; major steps always get a verified full backup. */
    public function planFor(PlanStep $step, StepHandler $handler, string $executionId): BackupPlan
    {
        $kind = $handler->backupKind($step);

        $snapshot = $step->type->isFileStep() || $kind === BackupKind::FileSnapshot;
        $wantsFull = $kind === BackupKind::Full || $step->type->isMajor();
        // One verified full backup per execution is enough; an earlier backup step already made it.
        $full = $wantsFull && ! $this->executionHasBackup($executionId);

        return new BackupPlan(
            $snapshot,
            $full,
            $handler->paths($step),
            __('minepilot::history.backup.name', ['execution' => substr($executionId, 0, 8)]),
            $wantsFull,
        );
    }

    private function executionHasBackup(string $executionId): bool
    {
        return ChangeRecord::query()
            ->where('execution_id', $executionId)
            ->where('status', ChangeStatus::Applied)
            ->whereNotNull('backup_uuid')
            ->exists();
    }
}
