<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Server;

use App\Models\Server;
use App\Repositories\Daemon\DaemonBackupRepository;
use App\Repositories\Daemon\DaemonFileRepository;
use App\Repositories\Daemon\DaemonServerRepository;

/**
 * Builds Pelican daemon repositories bound to one server. Not final on purpose:
 * tests mock it. Never calls the daemon itself.
 */
class DaemonRepositories
{
    public function files(Server $server): DaemonFileRepository
    {
        return (new DaemonFileRepository())->setServer($server);
    }

    public function server(Server $server): DaemonServerRepository
    {
        return (new DaemonServerRepository())->setServer($server);
    }

    public function backups(Server $server): DaemonBackupRepository
    {
        return (new DaemonBackupRepository())->setServer($server);
    }
}
