<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources;

/** Verdict of CompatibilityChecker. ok=false means a known mismatch; warnings also list what could not be verified. */
final readonly class CompatibilityReport
{
    /** @param list<string> $warnings human readable, already translated */
    public function __construct(
        public bool $ok,
        public array $warnings = [],
        public bool $manualDownloadRequired = false,
    ) {
    }
}
