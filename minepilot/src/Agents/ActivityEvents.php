<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use Illuminate\Support\Str;
use MinePilot\Ai\Dto\Usage;
use MinePilot\Conversation\ActivityEvent;
use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;
use MinePilot\Security\SecretRedactor;
use MinePilot\Support\Clock;

/**
 * Builds the activity events of the agent loop (AI calls, stops, errors). Input and output are redacted and
 * cut to the configured length first. Only builds objects; saving them is the caller's job (through RunGuard).
 */
final class ActivityEvents
{
    public function __construct(private readonly Clock $clock, private readonly SecretRedactor $redactor)
    {
    }

    /** An event that has started and is not finished yet. */
    public function started(RunRef $ref, ActivityType $type, string $title, ?string $input = null): ActivityEvent
    {
        return new ActivityEvent(
            (string) Str::uuid(),
            $ref->agentId,
            $ref->parentAgentId(),
            $type,
            $title,
            ActivityStatus::Running,
            $this->clock->now(),
            input: $this->clean($input),
        );
    }

    /** An event that happened at one moment (stopped, error). */
    public function instant(RunRef $ref, ActivityType $type, ActivityStatus $status, string $title, ?string $output = null): ActivityEvent
    {
        $now = $this->clock->now();

        return new ActivityEvent(
            (string) Str::uuid(),
            $ref->agentId,
            $ref->parentAgentId(),
            $type,
            $title,
            $status,
            $now,
            $now,
            output: $this->clean($output),
        );
    }

    public function finished(ActivityEvent $event, ActivityStatus $status, ?string $output = null, ?Usage $usage = null): ActivityEvent
    {
        return $event->finish($status, $this->clock->now(), $this->clean($output), $usage);
    }

    /** Swaps the event with the same id for its finished copy. Call inside RunGuard::mutate(). */
    public function replace(ConversationState $state, ActivityEvent $finished): void
    {
        foreach ($state->activity as $index => $event) {
            if ($event->id === $finished->id) {
                $state->activity[$index] = $finished;

                return;
            }
        }
    }

    private function clean(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        return mb_substr($this->redactor->redactText($text), 0, (int) config('minepilot.tool_activity_io_max_chars'));
    }
}
