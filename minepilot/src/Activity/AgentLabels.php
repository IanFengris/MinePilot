<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Activity;

use MinePilot\Agents\RunRef;
use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\ActivityType;

/** Human names of the agents of a conversation: "Main agent" and the title of each subagent's own event. */
final class AgentLabels
{
    /** @return array<string, string> agent id => label */
    public function forState(ConversationState $state): array
    {
        $labels = [RunRef::MAIN => __('minepilot::activity.agents.main')];

        foreach ($state->activity as $event) {
            if ($event->type === ActivityType::Subagent) {
                $labels[$event->agentId] = $event->title;
            }
        }

        return $labels;
    }

    /** @param array<string, string> $labels */
    public function resolve(array $labels, string $agentId): string
    {
        return $labels[$agentId] ?? $agentId;
    }
}
