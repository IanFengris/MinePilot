<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use MinePilot\Conversation\ConversationState;
use MinePilot\Plans\Execution\StaleRun;

/**
 * The four ids every subagent job carries (decision 7). assertCurrent() throws StaleRun inside a store
 * mutator, which aborts the write, so a late job never touches a newer or deleted conversation.
 */
final readonly class SubagentRunRef
{
    public function __construct(
        public int $userId,
        public int $serverId,
        public string $conversationId,
        public string $runId,
    ) {
    }

    public static function fromState(ConversationState $state): self
    {
        return new self($state->userId, $state->serverId, $state->id, $state->runId);
    }

    public function matches(ConversationState $state): bool
    {
        return $state->userId === $this->userId
            && $state->serverId === $this->serverId
            && $state->id === $this->conversationId
            && $state->runId === $this->runId;
    }

    /** @throws StaleRun when the conversation or run was replaced */
    public function assertCurrent(ConversationState $state): void
    {
        if (! $this->matches($state)) {
            throw new StaleRun();
        }
    }
}
