<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Server\Dto;

/** Live resource usage and power state of a server. */
final readonly class ServerResources
{
    public function __construct(
        public string $state,
        public float $cpuPercent = 0.0,
        public int $memoryBytes = 0,
        public int $memoryLimitBytes = 0,
        public int $diskBytes = 0,
        public int $uptimeSeconds = 0,
    ) {
    }

    public function isRunning(): bool
    {
        return $this->state === 'running';
    }
}
