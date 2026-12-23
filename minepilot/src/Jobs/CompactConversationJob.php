<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use MinePilot\Conversation\Compactor;

/**
 * Queue entry point of the "Compact now" button. Contains no logic: Compactor aborts when the conversation
 * or run no longer matches, and it never touches runStatus, so an idle or waiting run stays as it is.
 */
final class CompactConversationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Pelican's worker runs with --tries=3; one summary attempt is enough, the user can click again. */
    public int $tries = 1;

    /** Seconds the worker lets one summary run (config compaction_job_timeout_seconds); set in the constructor. */
    public int $timeout;

    public function __construct(
        public readonly int $userId,
        public readonly int $serverId,
        public readonly string $conversationId,
        public readonly string $runId,
    ) {
        $this->timeout = (int) config('minepilot.compaction_job_timeout_seconds');
        $this->onQueue((string) config('minepilot.queue'));
    }

    public function handle(Compactor $compactor): void
    {
        $compactor->compact($this->userId, $this->serverId, $this->conversationId, $this->runId);
    }
}
