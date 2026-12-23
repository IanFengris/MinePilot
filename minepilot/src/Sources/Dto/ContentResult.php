<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources\Dto;

/** One search hit from a content source. */
final readonly class ContentResult
{
    public function __construct(
        public string $sourceKey,
        public string $projectId,
        public string $name,
        public string $summary,
        public string $author,
        public ?string $url = null,
        public int $downloads = 0,
        public bool $manualDownloadRequired = false,
    ) {
    }
}
