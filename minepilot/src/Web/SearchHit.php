<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Web;

/** One web search result. Title and snippet are untrusted text. */
final readonly class SearchHit
{
    public function __construct(
        public string $title,
        public string $url,
        public string $snippet,
    ) {
    }
}
