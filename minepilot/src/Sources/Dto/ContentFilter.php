<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources\Dto;

/** Narrows a content search or version list to what the server can use. */
final readonly class ContentFilter
{
    /** @param list<string> $loaders e.g. ["paper", "bukkit"] or ["fabric"] */
    public function __construct(
        public ?string $gameVersion = null,
        public array $loaders = [],
        public ?string $kind = null,
        public int $limit = 10,
    ) {
    }
}
