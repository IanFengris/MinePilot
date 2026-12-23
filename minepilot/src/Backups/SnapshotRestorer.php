<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Backups;

use App\Models\Server;
use Illuminate\Support\Collection;
use MinePilot\Enums\ChangeStatus;
use MinePilot\Enums\StepType;
use MinePilot\Exceptions\RollbackFailed;
use MinePilot\Models\ChangeRecord;
use MinePilot\Models\FileSnapshot;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\GatewayPaths;

/**
 * Puts the files of a change back to the state stored in its snapshots and verifies the result.
 * Writes to the server (restore or delete) and is therefore called only by RollbackService.
 */
final class SnapshotRestorer
{
    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly GatewayPaths $paths,
        private readonly SnapshotStore $store,
    ) {
    }

    /** @throws RollbackFailed */
    public function assertRestorable(ChangeRecord $change): void
    {
        $allowed = [ChangeStatus::Applied, ChangeStatus::VerificationPending, ChangeStatus::Failed];
        if (! in_array($change->status, $allowed, true)) {
            throw new RollbackFailed('not_rollbackable', ['status' => $change->status->label()]);
        }

        $snapshots = $change->snapshots()->get();
        if ($snapshots->isEmpty()) {
            throw new RollbackFailed('no_snapshot');
        }

        if ($this->isIncomplete($change, $snapshots)) {
            throw new RollbackFailed('no_snapshot');
        }

        foreach ($snapshots as $snapshot) {
            if (! $snapshot->existed) {
                continue;
            }
            $content = $this->store->get($snapshot->disk_path) ?? throw new RollbackFailed('snapshot_expired');
            // Checked before anything is written: a damaged copy must never replace a working file.
            if (hash('sha256', $content) !== $snapshot->sha256) {
                throw new RollbackFailed('snapshot_damaged');
            }
        }
    }

    /**
     * Restoring only part of a change loses data (older versions pruned rows one by one, and a renamed
     * folder only ever had a row for its new name).
     *
     * @param  Collection<int, FileSnapshot>  $snapshots
     */
    private function isIncomplete(ChangeRecord $change, Collection $snapshots): bool
    {
        if ($change->step_type === StepType::FileRename && $snapshots->count() < 2) {
            return true;
        }
        if ($change->target_path !== null && ! $snapshots->contains('path', $change->target_path)) {
            return true;
        }

        // The file name carries the position in the change ("uuid-2.bin"): more positions than rows = rows are gone.
        $pattern = '/^'.preg_quote($change->uuid, '/').'-(\d+)\.bin$/';

        return $snapshots->contains(
            fn (FileSnapshot $snapshot): bool => preg_match($pattern, basename($snapshot->disk_path), $match) === 1
                && (int) $match[1] >= $snapshots->count(),
        );
    }

    public function exists(Server $server, string $path): bool
    {
        return $this->gateway->fileExists($server, $path);
    }

    /** sha256 of the file now, or null when it does not exist. */
    public function currentSha(Server $server, string $path): ?string
    {
        if (! $this->gateway->fileExists($server, $path)) {
            return null;
        }

        return hash('sha256', $this->gateway->readFile($server, $path));
    }

    /**
     * @return string|null sha256 the target path has after the restore (null when it was removed or unknown)
     *
     * @throws RollbackFailed
     */
    public function restore(Server $server, ChangeRecord $change): ?string
    {
        $snapshots = $change->snapshots()->orderBy('id')->get();

        // Existing files first, so a rename is undone before the new name is removed.
        foreach ($snapshots->where('existed', true) as $snapshot) {
            $this->restoreFile($server, $snapshot);
        }
        foreach ($snapshots->where('existed', false) as $snapshot) {
            $this->removeFile($server, $snapshot->path);
        }

        $target = $snapshots->firstWhere('path', $change->target_path);

        return $target instanceof FileSnapshot && $target->existed ? $target->sha256 : null;
    }

    private function restoreFile(Server $server, FileSnapshot $snapshot): void
    {
        $content = $this->store->get($snapshot->disk_path) ?? throw new RollbackFailed('snapshot_expired');

        $this->gateway->writeFile($server, $this->paths->allowed($snapshot->path), $content);

        // Verify by reading back; a mismatch must stop the rollback instead of reporting success.
        if ($this->currentSha($server, $snapshot->path) !== $snapshot->sha256) {
            throw new RollbackFailed('restore_mismatch');
        }
    }

    private function removeFile(Server $server, string $path): void
    {
        $path = $this->paths->allowed($path);

        if ($this->gateway->fileExists($server, $path)) {
            $this->gateway->deleteFiles($server, $this->paths->parent($path), [$this->paths->basename($path)]);
            if ($this->gateway->fileExists($server, $path)) {
                throw new RollbackFailed('delete_failed', ['path' => $path]);
            }
        }
    }
}
