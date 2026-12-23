<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Server\Dto;

use Carbon\CarbonImmutable;

/** One entry of a directory listing. */
final readonly class FileEntry
{
    public function __construct(
        public string $name,
        public string $path,
        public bool $isDir,
        public int $size,
        public ?CarbonImmutable $modifiedAt = null,
    ) {
    }
}
