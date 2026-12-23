<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Detection;

use MinePilot\Enums\ServerSoftware;

/** One row of the DetectionRules table: file evidence and egg keywords for one software. */
final readonly class DetectionRule
{
    /**
     * @param list<list<string>> $fileSets alternatives; a set matches when ALL its root-relative paths exist
     * @param list<string> $eggKeywords lower-case words searched in egg name, tags, images and startup
     */
    public function __construct(
        public ServerSoftware $software,
        public array $fileSets,
        public array $eggKeywords,
    ) {
    }
}
