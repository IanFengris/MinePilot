<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Activity;

use Carbon\CarbonImmutable;

/** One applied change of the conversation. The diff is null when there is nothing to show or the user may not read the file. */
final readonly class ChangeItem
{
    public function __construct(
        public string $id,
        public string $summary,
        public ?string $path,
        public string $stepLabel,
        public CarbonImmutable $at,
        public ?string $diff = null,
        public ?string $note = null,
    ) {
    }
}
