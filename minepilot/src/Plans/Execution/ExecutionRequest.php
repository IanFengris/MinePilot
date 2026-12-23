<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\Execution;

use MinePilot\Conversation\ConversationState;

/**
 * Everything that identifies ONE execution of an approved plan (decisions 7 and 8).
 * A job may act only while the stored conversation still matches all of it.
 */
final readonly class ExecutionRequest
{
    public function __construct(
        public int $userId,
        public int $serverId,
        public string $conversationId,
        public string $runId,
        public string $planId,
        public string $planHash,
        public string $executionId,
    ) {
    }

    /** SECURITY: a late job must never touch another conversation or run. */
    public function matches(ConversationState $state): bool
    {
        return $state->id === $this->conversationId
            && $state->userId === $this->userId
            && $state->serverId === $this->serverId
            && $state->runId === $this->runId;
    }
}
