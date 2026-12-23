<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Backups;

use App\Models\Server;
use MinePilot\Plans\Sleeper;
use MinePilot\Exceptions\BackupFailed;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\Dto\BackupInfo;
use RuntimeException;

/**
 * Creates a full Pelican backup through the gateway and waits until it is completed and successful.
 * Gives up after minepilot.backup_wait_seconds. Never reads or writes files.
 */
final class FullBackupRunner
{
    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly Sleeper $sleeper,
    ) {
    }

    /**
     * @return string the uuid of the verified backup
     *
     * @throws BackupFailed when the backup cannot be created, fails, or does not finish in time
     */
    public function run(Server $server, string $name): string
    {
        $info = $this->create($server, $name);
        $poll = max(1, (int) config('minepilot.backup_poll_seconds'));
        $limit = (int) config('minepilot.backup_wait_seconds');

        for ($waited = 0; ; $waited += $poll) {
            $info = $this->refresh($server, $info);
            if ($info->isCompleted) {
                return $info->isSuccessful ? $info->uuid : throw new BackupFailed('Backup did not succeed');
            }
            if ($waited >= $limit) {
                throw new BackupFailed('Backup did not finish in time');
            }
            $this->sleeper->sleep($poll);
        }
    }

    private function create(Server $server, string $name): BackupInfo
    {
        try {
            return $this->gateway->createBackup($server, $name);
        } catch (RuntimeException) {
            throw new BackupFailed('Backup could not be created');
        }
    }

    /** Returns the newest known state of the backup; keeps the old state when the listing fails. */
    private function refresh(Server $server, BackupInfo $info): BackupInfo
    {
        if ($info->isCompleted) {
            return $info;
        }

        try {
            foreach ($this->gateway->listBackups($server) as $listed) {
                if ($listed->uuid === $info->uuid) {
                    return $listed;
                }
            }
        } catch (RuntimeException) {
            // A failed listing is retried on the next poll; the time limit still applies.
        }

        return $info;
    }
}
