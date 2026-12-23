<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Backups;

use MinePilot\Models\FileSnapshot;
use MinePilot\Models\ServerSettings;
use MinePilot\Support\Clock;

/**
 * Applies the owner's retention settings to file snapshots: too old first, then oldest first above the size cap.
 * A change loses all its snapshots together, so it stays either fully restorable or not at all.
 * Only deletes snapshot rows and their files. Never touches server files or Pelican's own backups.
 */
final class RetentionService
{
    private const BYTES_PER_MB = 1048576;

    public function __construct(
        private readonly SnapshotStore $store,
        private readonly Clock $clock,
    ) {
    }

    /** The settings row of a server, created lazily from the config defaults. */
    public function settingsFor(int $serverId): ServerSettings
    {
        return ServerSettings::query()->firstOrCreate(
            ['server_id' => $serverId],
            (array) config('minepilot.snapshot_defaults'),
        );
    }

    /** Prunes every server that has snapshots, then sweeps files without a row. @return int number of snapshots deleted */
    public function pruneAll(): int
    {
        $deleted = 0;
        $serverIds = FileSnapshot::query()->distinct()->pluck('server_id');

        foreach ($serverIds as $serverId) {
            $deleted += $this->pruneServer((int) $serverId);
        }

        $this->sweepOrphans();

        return $deleted;
    }

    /** @return int number of snapshots deleted for this server */
    public function pruneServer(int $serverId): int
    {
        $settings = $this->settingsFor($serverId);

        return $this->pruneByAge($serverId, $settings->snapshot_retention_days)
            + $this->pruneBySize($serverId, $settings->snapshot_max_mb * self::BYTES_PER_MB);
    }

    private function pruneByAge(int $serverId, int $days): int
    {
        if ($days < 1) {
            return 0;
        }

        $deleted = 0;
        $changeIds = FileSnapshot::query()
            ->where('server_id', $serverId)
            ->where('created_at', '<', $this->clock->now()->subDays($days))
            ->distinct()
            ->pluck('change_record_id');

        foreach ($changeIds as $changeId) {
            $deleted += $this->removeChange((int) $changeId);
        }

        return $deleted;
    }

    private function pruneBySize(int $serverId, int $limitBytes): int
    {
        $total = (int) FileSnapshot::query()->where('server_id', $serverId)->sum('size_bytes');
        $deleted = 0;

        // Changes with only zero-size rows ("file did not exist") free nothing and are never candidates.
        $changes = FileSnapshot::query()
            ->where('server_id', $serverId)
            ->selectRaw('change_record_id, SUM(size_bytes) AS bytes')
            ->groupBy('change_record_id')
            ->havingRaw('SUM(size_bytes) > 0')
            ->orderByRaw('MIN(id)')
            ->toBase()
            ->get();

        foreach ($changes as $change) {
            if ($total <= $limitBytes) {
                break;
            }
            $total -= (int) $change->bytes;
            $deleted += $this->removeChange((int) $change->change_record_id);
        }

        return $deleted;
    }

    /** @return int number of snapshots deleted */
    private function removeChange(int $changeId): int
    {
        $query = FileSnapshot::query()->where('change_record_id', $changeId);
        $paths = (clone $query)->where('disk_path', '!=', '')->pluck('disk_path');

        // Rows first and in one statement: a crash leaves orphan files (swept later), never a partial set.
        $deleted = (int) $query->delete();

        foreach ($paths as $path) {
            $this->store->delete($path);
        }

        return $deleted;
    }

    /** Deleting a server or user cascades the rows but leaves the files. The age spares one being written now. */
    private function sweepOrphans(): void
    {
        $cutoff = $this->clock->now()->subDay()->getTimestamp();

        foreach ($this->store->chunks() as $paths) {
            $known = FileSnapshot::query()->whereIn('disk_path', $paths)->pluck('disk_path')->all();

            foreach (array_diff($paths, $known) as $path) {
                if ($this->store->lastModified($path) < $cutoff) {
                    $this->store->delete($path);
                }
            }
        }
    }
}
