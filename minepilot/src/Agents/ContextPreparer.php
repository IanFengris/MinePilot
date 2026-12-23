<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use MinePilot\Ai\Dto\ModelInfo;
use MinePilot\Conversation\BuiltContext;
use MinePilot\Conversation\Compactor;
use MinePilot\Conversation\ContextBuilder;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\TokenCounter;
use MinePilot\Enums\AgentRole;
use MinePilot\Support\CacheKeys;

/**
 * Builds the context of one step and, for the main agent, compacts the conversation first when it fills the
 * model's window (flow 8.2 step 4: synchronous, then rebuild). Subagents have short lists and are never compacted.
 */
final class ContextPreparer
{
    /** Seconds without a new automatic attempt after a compaction that stored nothing. */
    private const BACKOFF_SECONDS = 300;

    public function __construct(
        private readonly ContextBuilder $builder,
        private readonly TokenCounter $tokens,
        private readonly Compactor $compactor,
        private readonly RunGuard $guard,
    ) {
    }

    /** @throws StaleAgentRun when the conversation was replaced while compacting */
    public function prepare(RunRef $ref, ConversationState $state, User $user, Server $server, AgentRole $role, ModelInfo $model): BuiltContext
    {
        if ($ref->isMain() && $this->tokens->needsCompaction($state, $model) && ! Cache::has(CacheKeys::compactionBackoff($ref->conversationId))) {
            if ($this->compactor->compact($ref->userId, $ref->serverId, $ref->conversationId, $ref->runId)) {
                $state = $this->guard->current($ref) ?? throw new StaleAgentRun();
            } else {
                Cache::put(CacheKeys::compactionBackoff($ref->conversationId), true, self::BACKOFF_SECONDS);
            }
        }

        return $this->builder->build($state, $server, $user, $role, $ref->agentId, $model);
    }
}
