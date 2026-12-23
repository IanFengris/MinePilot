<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use Illuminate\Support\Str;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\PlanStatus;
use MinePilot\Enums\RunStatus;
use MinePilot\Support\Clock;

/**
 * Closes a run whose job may be gone (R-4 S4): answers every open tool call, cancels unfinished events and
 * plans, sets the run idle and gives it a new run id, so a job that is still alive can no longer write or
 * execute a further plan step. Changes only the given state; call it inside a store mutator.
 */
final class ForcedStop
{
    public function __construct(private readonly ActivityEvents $events, private readonly Clock $clock)
    {
    }

    public function close(ConversationState $state): void
    {
        $this->answerOpenCalls($state);

        $now = $this->clock->now();
        foreach ($state->activity as $index => $event) {
            if (! $event->status->isFinished()) {
                $state->activity[$index] = $event->finish(ActivityStatus::Cancelled, $now);
            }
        }
        foreach ($state->plans as $id => $plan) {
            if ($plan->status->isOpen() || $plan->status === PlanStatus::Approved || $plan->status === PlanStatus::Executing) {
                $state->plans[$id] = $plan->withStatus(PlanStatus::Cancelled);
            }
        }
        $state->activity[] = $this->events->instant(
            RunRef::of($state),
            ActivityType::Stopped,
            ActivityStatus::Cancelled,
            __('minepilot::chat.activity.stopped'),
        );

        $state->subagents = []; // nobody is left to report; kept, they would count as work in progress
        $state->runStatus = RunStatus::Idle;
        $state->cancelRequested = false;
        $state->runId = (string) Str::uuid();
    }

    /** Replaces subagent placeholders and answers calls without a result, so the next AI request stays valid. */
    private function answerOpenCalls(ConversationState $state): void
    {
        $text = __('minepilot::chat.tools.skipped_stopped');
        // Matches the placeholder of every spawn token of this run.
        $placeholder = substr(SubagentMarkers::running($state->runId.'.'), 0, -1);
        $answered = [];
        $calls = [];
        foreach ($state->messages as $index => $message) {
            if ($message->toolCalls !== []) {
                $calls = $message->toolCalls; // only the last answer of the AI can still be open
            }
            if ($message->role !== MessageRole::Tool || $message->toolCallId === null) {
                continue;
            }
            $answered[$message->toolCallId] = true;
            if (str_contains($message->text, $placeholder)) {
                $state->messages[$index] = new StoredMessage(
                    $message->id,
                    MessageRole::Tool,
                    $text,
                    $message->createdAt,
                    toolCallId: $message->toolCallId,
                );
            }
        }
        foreach ($calls as $call) {
            if (! isset($answered[$call->id])) {
                $state->messages[] = new StoredMessage(
                    (string) Str::uuid(),
                    MessageRole::Tool,
                    $text,
                    $this->clock->now(),
                    toolCallId: $call->id,
                );
            }
        }
    }
}
