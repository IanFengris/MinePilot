<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Server\Dto;

use Carbon\CarbonImmutable;

/** A Pelican backup of a server. */
final readonly class BackupInfo
{
    public function __construct(
        public string $uuid,
        public string $name,
        public bool $isCompleted,
        public bool $isSuccessful,
        public int $sizeBytes = 0,
        public ?CarbonImmutable $createdAt = null,
    ) {
    }
}
