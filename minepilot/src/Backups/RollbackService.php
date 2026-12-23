<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Backups;

use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use MinePilot\Access\AccessGuard;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\ChangeStatus;
use MinePilot\Enums\StepType;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Exceptions\RollbackConflict;
use MinePilot\Exceptions\RollbackFailed;
use MinePilot\Exceptions\ServerInConflict;
use MinePilot\Models\ChangeRecord;
use MinePilot\Models\FileSnapshot;
use MinePilot\Support\CacheKeys;
use Illuminate\Support\Str;
use Throwable;

/**
 * Undoes applied file changes from their snapshots. A rollback is itself a ChangeRecord with its own
 * snapshot of the state it replaces, so it can be undone too. Full-backup restores are NOT done here.
 */
final class RollbackService
{
    public function __construct(
        private readonly AccessGuard $access,
        private readonly SnapshotRestorer $restorer,
        private readonly BackupService $backups,
        private readonly ChangeRecorder $records,
    ) {
    }

    /**
     * Rolls back one change. Takes the server write lock so it never races a running plan.
     *
     * @return ChangeRecord the new record that documents the rollback
     *
     * @throws RollbackConflict when the file changed after MinePilot's edit and $force is false
     * @throws RollbackFailed|MinePilotException
     */
    public function rollbackChange(ChangeRecord $change, User $user, bool $force = false): ChangeRecord
    {
        $lock = Cache::lock(
            CacheKeys::serverWriteLock($change->server_id),
            (int) config('minepilot.executor_lock_seconds'),
        );

        try {
            return $lock->block(
                (int) config('minepilot.executor_lock_wait_seconds'),
                fn (): ChangeRecord => $this->apply($change, $user, $force),
            );
        } catch (LockTimeoutException) {
            throw new RollbackFailed('busy');
        }
    }

    /**
     * Rolls back every snapshot-protected change of one execution, newest first, without force.
     * SECURITY/CONCURRENCY: the caller (PlanExecutor) already holds the server write lock.
     */
    public function rollbackExecution(string $executionId, User $user): RollbackSummary
    {
        $changes = ChangeRecord::query()
            ->with('server') // one query for all; the panel refuses lazy loading in tests
            ->where('execution_id', $executionId)
            ->orderByDesc('step_index')
            ->get();

        $done = 0;
        $skipped = 0;
        foreach ($changes as $change) {
            if (! $change->snapshots()->exists()) {
                // Folders, jars and archives are only in the full backup: say so instead of leaving them out.
                $skipped += $this->changedFiles($change) ? 1 : 0;
                continue;
            }
            try {
                $this->apply($change, $user, false);
                $done++;
            } catch (MinePilotException) {
                $skipped++;
            }
        }

        return new RollbackSummary($done, $skipped);
    }

    private function changedFiles(ChangeRecord $change): bool
    {
        return in_array($change->status, [ChangeStatus::Applied, ChangeStatus::VerificationPending], true)
            && ($change->step_type->isFileStep() || in_array($change->step_type, [StepType::ContentInstall, StepType::ContentRemove, StepType::ArchiveExtract], true));
    }

    private function apply(ChangeRecord $change, User $user, bool $force): ChangeRecord
    {
        $change->refresh();
        $server = $change->server;

        if ($server->isInConflictState()) {
            throw new ServerInConflict();
        }
        $this->access->assert($user, $server, AiPermission::FileWrite);
        $this->restorer->assertRestorable($change);
        $this->assertFilePermissions($change, $user);
        if (! $force) {
            $this->assertNoConflict($change);
        }

        $record = $this->records->open(
            $server,
            $user,
            $change->plan_hash,
            $change->step_index,
            $change->step_type,
            $change->target_path,
            __('minepilot::history.rollback.summary', ['summary' => $change->summary]),
            (string) Str::uuid(),
            null,
        );

        try {
            $paths = $change->snapshots()->pluck('path')->all();
            $this->backups->protect($server, $record, new BackupPlan(true, false, $paths));
            $this->records->started($record);
            $after = $this->restorer->restore($server, $change);
            $this->rememberResult($change, $record);
            $change->update(['status' => ChangeStatus::RolledBack]);
            $this->records->complete($record, ChangeStatus::Applied, $after, null);
        } catch (Throwable $e) {
            $this->records->fail($record, $e);
            throw $e;
        }

        return $record;
    }

    /** Stores what the rollback left at every path, so undoing it can tell newer edits from its own result. */
    private function rememberResult(ChangeRecord $change, ChangeRecord $rollback): void
    {
        foreach ($change->snapshots()->get() as $restored) {
            $rollback->snapshots()->where('path', $restored->path)
                ->update(['after_sha256' => $restored->existed ? $restored->sha256 : FileSnapshot::ABSENT]);
        }
    }

    /** Undoing may delete or recreate files, which needs more than the right to edit them. */
    private function assertFilePermissions(ChangeRecord $change, User $user): void
    {
        foreach ($change->snapshots()->get() as $snapshot) {
            if ($this->restorer->exists($change->server, $snapshot->path) === $snapshot->existed) {
                continue;
            }
            $this->access->assert($user, $change->server, $snapshot->existed ? AiPermission::FileCreate : AiPermission::FileDelete);
        }
    }

    /** @throws RollbackConflict */
    private function assertNoConflict(ChangeRecord $change): void
    {
        $snapshots = $change->snapshots()->orderBy('id')->get();
        // A rename's new name is expected to hold what the old name held.
        $renamed = $change->step_type === StepType::FileRename ? $snapshots->firstWhere('existed', true) : null;
        $movedSha = $renamed?->sha256;

        foreach ($snapshots as $snapshot) {
            $current = $this->restorer->currentSha($change->server, $snapshot->path);

            $conflict = match (true) {
                $snapshot->after_sha256 !== null => ($current ?? FileSnapshot::ABSENT) !== $snapshot->after_sha256,
                // The state MinePilot left behind is known exactly.
                $snapshot->path === $change->target_path && $change->after_sha256 !== null => $current !== $change->after_sha256,
                // Missing: restoring or removing it overwrites nothing. But a write never removes a file, and a rename
                // leaves one of its two names: when they are gone, someone else deleted the file.
                $current === null => $snapshot->existed
                    ? $change->step_type === StepType::FileWrite
                    : $renamed !== null && $this->restorer->currentSha($change->server, $renamed->path) === null,
                // An applied change left no file here (delete, old name of a rename); otherwise it may be untouched.
                $snapshot->existed => $change->status === ChangeStatus::Applied || $current !== $snapshot->sha256,
                default => $current !== $movedSha,
            };

            if ($conflict) {
                throw new RollbackConflict($snapshot->path);
            }
        }
    }
}
