<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use Illuminate\Bus\Batch;
use MinePilot\Jobs\FinishSubagentsJob;

/**
 * Callback of Bus::batch()->finally(): runs when every subagent job finished or failed. It only queues
 * FinishSubagentsJob (a serialised callback has no container), which does the real work.
 */
final readonly class SubagentBatchFinished
{
    /** @param list<string> $agentIds */
    public function __construct(private SubagentRunRef $ref, private string $token, private array $agentIds)
    {
    }

    public function __invoke(Batch $batch): void
    {
        FinishSubagentsJob::dispatch($this->ref->userId, $this->ref->serverId, $this->ref->conversationId, $this->ref->runId, $this->token, $this->agentIds);
    }
}
