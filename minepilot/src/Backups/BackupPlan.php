<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Backups;

/** What must exist before a step may run: file snapshots of the touched paths and/or a verified full backup. */
final readonly class BackupPlan
{
    /** @param list<string> $paths root-relative paths the step touches */
    public function __construct(
        public bool $snapshot,
        public bool $full,
        public array $paths,
        public string $backupName = '',
        public bool $coveredByFull = false,
        /** A folder or a file too big to snapshot makes the service take a full backup instead of failing (renames). */
        public bool $fullOnDemand = false,
    ) {
    }
}
