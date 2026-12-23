<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Activity;

use Carbon\CarbonImmutable;
use MinePilot\Enums\DecisionSource;

/** One entry of the "Decisions" section: a short assistant text, or a reviewer note about a plan. */
final readonly class DecisionItem
{
    public function __construct(
        public DecisionSource $source,
        public string $text,
        public CarbonImmutable $at,
        public ?string $context = null,
    ) {
    }
}
