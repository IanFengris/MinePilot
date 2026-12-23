<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Backups;

use MinePilot\Enums\BackupKind;
use MinePilot\Enums\ChangeStatus;
use MinePilot\Enums\StepType;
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
        // backup_restore never gets an extra full backup: a new one would count against the Pelican backup
        // limit and could block exactly the restore the user needs. The backup being restored is its safety net.
        $isRestore = $step->type === StepType::BackupRestore;
        $wantsFull = $kind === BackupKind::Full || ($step->type->isMajor() && ! $isRestore);
        // One verified full backup per execution is enough; an earlier backup step already made it.
        $hasBackup = $this->executionHasBackup($executionId);
        $full = $wantsFull && ! $hasBackup;
        // A rename of a folder or a big file cannot be snapshotted; it is then covered by a full backup,
        // taken on demand by BackupService (review R-2 S5).
        $isRename = $step->type === StepType::FileRename;

        return new BackupPlan(
            $snapshot,
            $full,
            $handler->paths($step),
            __('minepilot::history.backup.name', ['execution' => substr($executionId, 0, 8)]),
            $wantsFull || ($isRename && $hasBackup),
            $isRename && ! $wantsFull && ! $hasBackup,
        );
    }

    /** Name of the one DB query a policy makes: did an earlier step of this execution already take a backup? */
    private function executionHasBackup(string $executionId): bool
    {
        return ChangeRecord::query()
            ->where('execution_id', $executionId)
            ->where('status', ChangeStatus::Applied)
            ->whereNotNull('backup_uuid')
            ->exists();
    }
}
