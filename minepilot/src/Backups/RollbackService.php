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
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Exceptions\RollbackConflict;
use MinePilot\Exceptions\RollbackFailed;
use MinePilot\Models\ChangeRecord;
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
            ->where('execution_id', $executionId)
            ->whereHas('snapshots')
            ->orderByDesc('step_index')
            ->get();

        $done = 0;
        $skipped = 0;
        foreach ($changes as $change) {
            try {
                $this->apply($change, $user, false);
                $done++;
            } catch (MinePilotException) {
                $skipped++;
            }
        }

        return new RollbackSummary($done, $skipped);
    }

    private function apply(ChangeRecord $change, User $user, bool $force): ChangeRecord
    {
        $change->refresh();
        $server = $change->server;

        $this->access->assert($user, $server, AiPermission::FileWrite);
        $this->restorer->assertRestorable($change);
        if (! $force) {
            $this->assertNoConflict($change);
        }

        $record = $this->records->open(
            $server, $user, $change->plan_hash, $change->step_index, $change->step_type, $change->target_path,
            __('minepilot::history.rollback.summary', ['summary' => $change->summary]),
            (string) Str::uuid(), null,
        );

        try {
            $paths = $change->snapshots()->pluck('path')->all();
            $this->backups->protect($server, $record, new BackupPlan(true, false, $paths));
            $after = $this->restorer->restore($server, $change);
            $change->update(['status' => ChangeStatus::RolledBack]);
            $this->records->complete($record, ChangeStatus::Applied, $after, null);
        } catch (Throwable $e) {
            $this->records->fail($record, $e);
            throw $e;
        }

        return $record;
    }

    /** @throws RollbackConflict */
    private function assertNoConflict(ChangeRecord $change): void
    {
        if ($change->after_sha256 === null || $change->target_path === null) {
            return;
        }

        if ($this->restorer->currentSha($change->server, $change->target_path) !== $change->after_sha256) {
            throw new RollbackConflict($change->target_path);
        }
    }
}
