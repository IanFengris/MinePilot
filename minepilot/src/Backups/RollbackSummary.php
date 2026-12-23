<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Backups;

/** Result of rolling back all changes of one execution. */
final readonly class RollbackSummary
{
    public function __construct(public int $rolledBack = 0, public int $skipped = 0)
    {
    }
}
