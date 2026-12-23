<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Fakes;

use MinePilot\Plans\Sleeper;

/** Records the requested waits and never really sleeps. */
final class RecordingSleeper extends Sleeper
{
    /** @var list<int> */
    public array $slept = [];

    public function sleep(int $seconds): void
    {
        $this->slept[] = $seconds;
    }
}
