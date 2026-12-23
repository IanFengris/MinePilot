<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\MessageRole;

/** Knows where each agent's messages live: the main agent in $state->messages, subagents in $state->subagents. */
final class Transcript
{
    /** Call inside RunGuard::mutate(). */
    public function append(ConversationState $state, StoredMessage $message): void
    {
        if ($message->agentId === RunRef::MAIN) {
            $state->messages[] = $message;

            return;
        }

        $state->subagents[$message->agentId][] = $message;
    }

    /** True when a tool result for this call id is already stored (a background batch may deliver it first). */
    public function hasToolResult(ConversationState $state, string $agentId, string $callId): bool
    {
        foreach ($this->of($state, $agentId) as $message) {
            if ($message->role === MessageRole::Tool && $message->toolCallId === $callId) {
                return true;
            }
        }

        return false;
    }

    /** @return list<StoredMessage> */
    public function of(ConversationState $state, string $agentId): array
    {
        return $agentId === RunRef::MAIN ? $state->messages : ($state->subagents[$agentId] ?? []);
    }
}
