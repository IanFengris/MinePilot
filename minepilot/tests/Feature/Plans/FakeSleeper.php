<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Feature\Plans;

use Closure;
use MinePilot\Plans\Sleeper;

/** Sleeper that never waits: it counts the seconds and can run a hook to change the fake server meanwhile. */
final class FakeSleeper extends Sleeper
{
    public int $total = 0;

    /** @var (Closure(int): void)|null called with the total seconds slept so far */
    public ?Closure $onSleep = null;

    public function sleep(int $seconds): void
    {
        $this->total += $seconds;
        if ($this->onSleep !== null) {
            ($this->onSleep)($this->total);
        }
    }
}
