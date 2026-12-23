<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use MinePilot\Conversation\ConversationState;

/**
 * The conversation id and run id a plan action belongs to (decision 7). The UI captures it when it
 * renders a plan card; every transition checks it against the stored conversation, so a stale card or a
 * late job can never act on a new conversation. Holds data only.
 */
final readonly class ConversationRef
{
    public function __construct(public string $conversationId, public string $runId)
    {
    }

    public static function of(ConversationState $state): self
    {
        return new self($state->id, $state->runId);
    }

    public function matches(ConversationState $state): bool
    {
        return $state->id === $this->conversationId && $state->runId === $this->runId;
    }
}
