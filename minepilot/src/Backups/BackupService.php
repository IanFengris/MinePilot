<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Backups;

use App\Models\Server;
use MinePilot\Exceptions\BackupFailed;
use MinePilot\Exceptions\FileTooLarge;
use MinePilot\Models\ChangeRecord;
use MinePilot\Models\FileSnapshot;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\GatewayPaths;
use RuntimeException;

/**
 * Makes the protection a BackupPlan asks for BEFORE a step runs: a verified full backup and/or a file
 * snapshot of every touched file. Throws BackupFailed when it cannot, and the caller must then not write.
 * Only reads from the server (plus createBackup); it never changes server files.
 */
final class BackupService
{
    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly GatewayPaths $paths,
        private readonly SnapshotStore $store,
        private readonly FullBackupRunner $full,
    ) {
    }

    /**
     * @return string|null the uuid of the full backup when one was made, otherwise null
     *
     * @throws BackupFailed
     */
    public function protect(Server $server, ChangeRecord $record, BackupPlan $plan): ?string
    {
        $uuid = $plan->full ? $this->full->run($server, $plan->backupName) : null;
        $covered = $plan->coveredByFull;

        if ($plan->snapshot) {
            foreach (array_values($plan->paths) as $position => $path) {
                $skipped = $this->snapshot($server, $record, $this->allowed($path), $position, $covered);
                if (! $skipped) {
                    continue;
                }
                if (! $plan->fullOnDemand || $uuid !== null) {
                    throw new BackupFailed('Snapshot could not be made');
                }
                // Folder or oversized file: the full backup is its protection (S5).
                $uuid = $this->full->run($server, $plan->backupName);
                $covered = true;
            }
        }

        return $uuid;
    }

    /**
     * @return bool true when the path was NOT snapshotted (folder or too big) and the caller must provide a full backup
     *
     * @throws BackupFailed
     */
    private function snapshot(Server $server, ChangeRecord $record, string $path, int $position, bool $covered): bool
    {
        try {
            if (! $this->gateway->fileExists($server, $path)) {
                $this->save($server, $record, $path, null, $position);

                return false;
            }
            $this->save($server, $record, $path, $this->gateway->readFile($server, $path), $position);

            return false;
        } catch (RuntimeException $e) {
            if ($e instanceof BackupFailed) {
                throw $e;
            }
            $unsnapshottable = $e instanceof FileTooLarge || $this->isFolder($server, $path);
            // A folder, or a file too big to snapshot, is only acceptable when a full backup covers it.
            if (! $unsnapshottable) {
                throw new BackupFailed('Snapshot could not be made');
            }

            return ! $covered;
        }
    }

    private function save(Server $server, ChangeRecord $record, string $path, ?string $content, int $position): void
    {
        $diskPath = $content === null
            ? ''
            : $this->store->put((string) $server->uuid, $record->uuid, $position, $content);

        FileSnapshot::query()->create([
            'change_record_id' => $record->id,
            'server_id' => $server->id,
            'path' => $path,
            'disk_path' => $diskPath,
            'sha256' => $content === null ? '' : hash('sha256', $content),
            // What it takes on disk (encrypted is bigger), which is what the retention limit is about.
            'size_bytes' => $content === null ? 0 : $this->store->size($diskPath),
            'existed' => $content !== null,
            // Nothing was changed yet; ChangeRecorder::started() clears it when the change begins.
            'after_sha256' => $content === null ? FileSnapshot::ABSENT : hash('sha256', $content),
        ]);
    }

    private function isFolder(Server $server, string $path): bool
    {
        try {
            foreach ($this->gateway->listDirectory($server, $this->paths->parent($path)) as $entry) {
                if ($entry->name === $this->paths->basename($path)) {
                    return $entry->isDir;
                }
            }
        } catch (RuntimeException) {
            return false;
        }

        return false;
    }

    /** SECURITY: denied paths (.pelican*, .wings*) are never snapshotted or restored. */
    private function allowed(string $path): string
    {
        return $this->paths->allowed($path);
    }
}
