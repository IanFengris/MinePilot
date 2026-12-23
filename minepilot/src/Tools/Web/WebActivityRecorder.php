<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools\Web;

use Illuminate\Support\Str;
use MinePilot\Ai\Dto\Citation;
use MinePilot\Conversation\ActivityEvent;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;
use MinePilot\Enums\AgentRole;
use MinePilot\Support\Clock;
use MinePilot\Tools\ToolContext;
use MinePilot\Web\TrustedUrls;

/**
 * Appends the activity event (with its citations) of a finished web tool call to the conversation
 * state of the caller. The tool runs inside the store's update(), so the state is saved by the caller.
 * Only short, already-limited text goes into the event; page bodies are never stored here.
 */
final class WebActivityRecorder
{
    public function __construct(private readonly Clock $clock)
    {
    }

    /** Web tools are read-only research: main agent and subagents, never the reviewer. */
    public function isAvailableTo(AgentRole $role): bool
    {
        return $role === AgentRole::Main || $role === AgentRole::Subagent;
    }

    /**
     * @param  list<Citation>  $citations
     * @param  bool  $searchHits  the citations are web_search hits, which TrustedUrls lets the AI open
     */
    public function record(
        ToolContext $context,
        string $title,
        string $input,
        string $output,
        ActivityStatus $status,
        array $citations = [],
        bool $searchHits = false,
    ): void {
        $limit = (int) config('minepilot.web_activity_text_chars');
        $now = $this->clock->now();
        $context->state->activity[] = new ActivityEvent(
            ($searchHits ? TrustedUrls::SEARCH_EVENT_PREFIX : '').Str::uuid(),
            $context->agentId,
            null,
            ActivityType::ToolCall,
            Str::limit($title, $limit),
            $status,
            $now,
            $now,
            Str::limit($input, $limit),
            Str::limit($output, $limit),
            null,
            $citations,
        );
    }
}
