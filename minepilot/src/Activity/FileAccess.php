<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Activity;

use Carbon\CarbonImmutable;

/** One path the AI touched with a tool, how often, and how many of those calls failed. */
final readonly class FileAccess
{
    public function __construct(
        public string $path,
        public int $count,
        public int $failedCount,
        public CarbonImmutable $lastAt,
    ) {
    }
}
