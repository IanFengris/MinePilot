<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use Illuminate\Support\Str;
use MinePilot\Conversation\ActivityEvent;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\RunStatus;
use MinePilot\Support\Clock;

/**
 * Writes the end of a step into the conversation: finished, stopped, failed or cut by the step cap. For the
 * main agent this also sets the run status; for a subagent only an activity event is written, because the
 * subagent loop (MC-13) reports to the main agent. Every write checks the run ids (RunGuard).
 */
final class RunFinisher
{
    public function __construct(
        private readonly RunGuard $guard,
        private readonly ActivityEvents $events,
        private readonly Transcript $transcript,
        private readonly Clock $clock,
    ) {
    }

    /** The turn is over (the AI answered without tool calls). Returns the saved state. */
    public function idle(RunRef $ref): ConversationState
    {
        return $this->guard->mutate($ref, static function (ConversationState $state) use ($ref): void {
            // Cancelling too: a Stop that landed after the answer was applied has nothing left to stop.
            if ($ref->isMain() && ($state->runStatus === RunStatus::Running || $state->runStatus === RunStatus::Cancelling)) {
                $state->runStatus = RunStatus::Idle;
                $state->cancelRequested = false;
            }
        });
    }

    /** Stop was pressed: record it and give the conversation back to the user. */
    public function stopped(RunRef $ref): void
    {
        $event = $this->events->instant($ref, ActivityType::Stopped, ActivityStatus::Cancelled, __('minepilot::chat.activity.stopped'));

        $this->guard->mutate($ref, static function (ConversationState $state) use ($ref, $event): void {
            $state->activity[] = $event;
            if ($ref->isMain()) {
                $state->runStatus = RunStatus::Idle;
                $state->cancelRequested = false;
            }
        });
    }

    /** The step failed: the main agent says why in the chat and the run becomes "failed". */
    public function failed(RunRef $ref, string $text): void
    {
        $event = $this->events->instant($ref, ActivityType::Error, ActivityStatus::Failed, __('minepilot::chat.activity.error'), $text);
        $this->end($ref, $event, $text, RunStatus::Failed);
    }

    /** Safety stop against endless loops (config max_steps_per_turn). */
    public function stepLimit(RunRef $ref): void
    {
        $text = __('minepilot::chat.errors.step_limit');
        $event = $this->events->instant($ref, ActivityType::Error, ActivityStatus::Failed, __('minepilot::chat.activity.step_limit'), $text);
        $this->end($ref, $event, $text, RunStatus::Idle);
    }

    private function end(RunRef $ref, ActivityEvent $event, string $text, RunStatus $status): void
    {
        $message = new StoredMessage((string) Str::uuid(), MessageRole::Assistant, $text, $this->clock->now(), agentId: $ref->agentId);

        $this->guard->mutate($ref, function (ConversationState $state) use ($ref, $event, $message, $status): void {
            $state->activity[] = $event;
            if (! $ref->isMain()) {
                return;
            }
            $this->transcript->append($state, $message);
            $state->runStatus = $status;
            $state->cancelRequested = false;
        });
    }
}
