<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Chat;

use Illuminate\Support\Str;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\MessageRole;
use MinePilot\Support\Clock;

/**
 * Closes the open pending interaction of a conversation: writes the tool result the user's click stands for
 * (so the AI's tool call always has an answer) and clears `pending`. Call inside a store mutator.
 */
final class PendingReplies
{
    public function __construct(private readonly Clock $clock)
    {
    }

    public function resolve(ConversationState $state, string $text): void
    {
        $pending = $state->pending;
        if ($pending === null) {
            return;
        }

        if ($pending->toolCallId !== null) {
            $state->messages[] = new StoredMessage(
                (string) Str::uuid(),
                MessageRole::Tool,
                $text,
                $this->clock->now(),
                toolCallId: $pending->toolCallId,
            );
        }
        $state->pending = null;
    }
}
