<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use MinePilot\Backups\RetentionService;

/** Daily housekeeping: deletes file snapshots beyond each server's retention days and size cap. */
final class PruneBackupsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Pelican's worker runs with --tries=3; pruning once per run is enough. */
    public int $tries = 1;

    public function __construct()
    {
        $this->onQueue((string) config('minepilot.queue'));
    }

    public function handle(RetentionService $retention): void
    {
        $retention->pruneAll();
    }
}
