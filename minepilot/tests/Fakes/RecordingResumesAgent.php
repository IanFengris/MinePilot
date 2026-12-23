<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Fakes;

use MinePilot\Jobs\Contracts\ResumesAgent;

/** Test double: remembers every resume() call. */
final class RecordingResumesAgent implements ResumesAgent
{
    /** @var list<array{int, int, string, string}> */
    public array $calls = [];

    public function resume(int $userId, int $serverId, string $conversationId, string $runId): void
    {
        $this->calls[] = [$userId, $serverId, $conversationId, $runId];
    }
}
