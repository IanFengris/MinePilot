<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Detection\Dto;

use MinePilot\Detection\ContentKind;

/** One plugin, mod or pack found on a server. Derived from file names only; jar contents are unreadable. */
final readonly class InstalledContent
{
    public function __construct(
        public string $name,
        public ?string $version,
        public string $file,
        public ContentKind $kind,
        public bool $hasDataFolder = false,
    ) {
    }
}
