<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Activity;

use Illuminate\Support\Str;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\DecisionSource;
use MinePilot\Enums\MessageRole;

/**
 * Short summaries of what the assistant said (main agent messages with text) and the reviewer's notes
 * on each plan. Texts are cut to the configured length; messages are already redacted in the state.
 */
final class DecisionsSummary
{
    /** @return list<DecisionItem> */
    public function build(ConversationState $state): array
    {
        // Str::limit appends "...", which counts towards the configured length.
        $limit = (int) config('minepilot.activity_decision_chars') - 3;
        $items = [];

        foreach ($state->messages as $message) {
            if ($this->isDecision($message)) {
                $items[] = new DecisionItem(DecisionSource::Assistant, Str::limit(trim($message->text), $limit), $message->createdAt);
            }
        }

        foreach ($state->plans as $plan) {
            foreach ($plan->reviewerNotes as $note) {
                $items[] = new DecisionItem(DecisionSource::Reviewer, Str::limit(trim($note), $limit), $plan->createdAt, $plan->title);
            }
        }

        usort($items, static fn (DecisionItem $a, DecisionItem $b): int => $a->at <=> $b->at);

        return $items;
    }

    private function isDecision(StoredMessage $message): bool
    {
        return $message->role === MessageRole::Assistant && trim($message->text) !== '';
    }
}
