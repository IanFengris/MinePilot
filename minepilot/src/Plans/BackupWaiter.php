<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use App\Models\Server;
use MinePilot\Exceptions\BackupFailed;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\Dto\BackupInfo;

/**
 * Waits until a Pelican backup is completed (config minepilot.backup_wait_timeout_seconds).
 * Time is counted in sleeps, so tests need no real waiting. Never creates or deletes anything.
 */
final class BackupWaiter
{
    /** Used when the matching config key is missing (plan MC-09: 10 minutes). */
    private const DEFAULT_TIMEOUT_SECONDS = 600;
    private const DEFAULT_INTERVAL_SECONDS = 5;

    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly Sleeper $sleeper,
    ) {
    }

    /** @throws BackupFailed when the backup failed or does not finish in time */
    public function complete(Server $server, BackupInfo $backup): BackupInfo
    {
        $timeout = (int) config('minepilot.backup_wait_timeout_seconds', self::DEFAULT_TIMEOUT_SECONDS);
        $interval = max(1, (int) config('minepilot.backup_poll_interval_seconds', self::DEFAULT_INTERVAL_SECONDS));
        $elapsed = 0;
        $current = $backup;

        while (! $current->isCompleted) {
            if ($elapsed >= $timeout) {
                throw new BackupFailed('Backup did not finish in time');
            }
            $this->sleeper->sleep($interval);
            $elapsed += $interval;
            $current = $this->find($server, $backup->uuid) ?? $current;
        }

        if (! $current->isSuccessful) {
            throw new BackupFailed('Backup finished with an error');
        }

        return $current;
    }

    private function find(Server $server, string $uuid): ?BackupInfo
    {
        foreach ($this->gateway->listBackups($server) as $backup) {
            if ($backup->uuid === $uuid) {
                return $backup;
            }
        }

        return null;
    }
}
