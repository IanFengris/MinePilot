<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Activity;

use MinePilot\Ai\Dto\Usage;

/** Token usage per agent plus the total. Informational only: nothing limits or charges anything. */
final readonly class TokenUsageReport
{
    /** @param list<UsageRow> $rows */
    public function __construct(public array $rows, public Usage $total)
    {
    }
}
