<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Support;

use Carbon\CarbonImmutable;

/**
 * Thin wrapper over now() so tests can freeze time with travelTo()/Carbon::setTestNow().
 */
final class Clock
{
    public function now(): CarbonImmutable
    {
        return now()->toImmutable();
    }

    public function timestamp(): int
    {
        return $this->now()->getTimestamp();
    }
}
