<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use MinePilot\Conversation\ConversationState;

/**
 * The ids that tie a queued job to one agent of one run (decision 7): user, server, conversation id, run id
 * and agent id. Holds data only.
 */
final readonly class RunRef
{
    /** Agent id of the main agent; subagents use "sub-<n>". */
    public const MAIN = 'main';

    public function __construct(
        public int $userId,
        public int $serverId,
        public string $conversationId,
        public string $runId,
        public string $agentId = self::MAIN,
    ) {
    }

    public static function of(ConversationState $state, string $agentId = self::MAIN): self
    {
        return new self($state->userId, $state->serverId, $state->id, $state->runId, $agentId);
    }

    /** SECURITY: a late job must never act on another conversation or run. */
    public function matches(ConversationState $state): bool
    {
        return $state->id === $this->conversationId
            && $state->runId === $this->runId
            && $state->userId === $this->userId
            && $state->serverId === $this->serverId;
    }

    public function isMain(): bool
    {
        return $this->agentId === self::MAIN;
    }

    /** Parent of a subagent's events; the main agent has none. */
    public function parentAgentId(): ?string
    {
        return $this->isMain() ? null : self::MAIN;
    }
}
