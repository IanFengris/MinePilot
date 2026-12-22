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

    /** Prunes every server that has snapshots. @return int number of snapshots deleted */
    public function pruneAll(): int
    {
        $deleted = 0;
        $serverIds = FileSnapshot::query()->distinct()->pluck('server_id');

        foreach ($serverIds as $serverId) {
            $deleted += $this->pruneServer((int) $serverId);
        }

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
        $old = FileSnapshot::query()
            ->where('server_id', $serverId)
            ->where('created_at', '<', $this->clock->now()->subDays($days))
            ->lazyById();

        foreach ($old as $snapshot) {
            $this->remove($snapshot);
            $deleted++;
        }

        return $deleted;
    }

    private function pruneBySize(int $serverId, int $limitBytes): int
    {
        $total = (int) FileSnapshot::query()->where('server_id', $serverId)->sum('size_bytes');
        $deleted = 0;

        // Zero-size rows ("file did not exist") free nothing and are the only record of a created file: keep them.
        foreach (FileSnapshot::query()->where('server_id', $serverId)->where('size_bytes', '>', 0)->lazyById() as $snapshot) {
            if ($total <= $limitBytes) {
                break;
            }
            $total -= $snapshot->size_bytes;
            $this->remove($snapshot);
            $deleted++;
        }

        return $deleted;
    }

    private function remove(FileSnapshot $snapshot): void
    {
        if ($snapshot->disk_path !== '') {
            $this->store->delete($snapshot->disk_path);
        }
        $snapshot->delete();
    }
}
