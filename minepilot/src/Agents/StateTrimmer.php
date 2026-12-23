<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use MinePilot\Conversation\ActivityEvent;
use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\ActivityType;
use MinePilot\Enums\MessageRole;

/**
 * Keeps the cached conversation from growing without bound (R-3 S11): old finished activity events and old
 * messages that are already summarised are dropped. Runs inside a store mutator (RunGuard). Never drops a
 * running event, a subagent event (reports are read from it) or a tool call that has no result yet.
 */
final class StateTrimmer
{
    public function trim(ConversationState $state): void
    {
        $this->trimActivity($state);
        $this->trimMessages($state);
    }

    private function trimActivity(ConversationState $state): void
    {
        $excess = count($state->activity) - (int) config('minepilot.activity_keep_events');
        if ($excess <= 0) {
            return;
        }
        $state->activity = array_values(array_filter($state->activity, static function (ActivityEvent $event) use (&$excess): bool {
            if ($excess <= 0 || $event->type === ActivityType::Subagent || ! $event->status->isFinished()) {
                return true;
            }
            $excess--;

            return false;
        }));
    }

    /** Drops only messages before summarizedUntil and moves that index along, so the AI context is unchanged. */
    private function trimMessages(ConversationState $state): void
    {
        $drop = min($state->summarizedUntil, count($state->messages) - (int) config('minepilot.conversation_max_messages'));
        if ($drop <= 0) {
            return;
        }

        $answered = [];
        foreach ($state->messages as $message) {
            if ($message->role === MessageRole::Tool && $message->toolCallId !== null) {
                $answered[$message->toolCallId] = true;
            }
        }
        for ($i = 0; $i < $drop; $i++) {
            foreach ($state->messages[$i]->toolCalls as $call) {
                if (! isset($answered[$call->id])) {
                    $drop = $i; // cut in front of the unanswered call
                    break 2;
                }
            }
        }
        if ($drop <= 0) {
            return;
        }

        $state->messages = array_slice($state->messages, $drop);
        $state->summarizedUntil -= $drop;
    }
}
