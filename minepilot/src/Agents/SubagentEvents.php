<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use Illuminate\Support\Str;
use MinePilot\Conversation\ActivityEvent;
use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;
use MinePilot\Security\SecretRedactor;
use MinePilot\Support\Clock;

/**
 * Creates and finishes the one activity event per subagent (type Subagent, parent = main). A running event
 * is also the signal "the main agent is waiting for subagents" (see SubagentRunner::isWaiting). Mutates only
 * the state it is given; callers run it inside ConversationStore::update()/updateIfExists().
 */
final class SubagentEvents
{
    /** Agent id of the main agent, the parent of every subagent. */
    public const PARENT_AGENT_ID = 'main';

    public function __construct(private readonly Clock $clock, private readonly SecretRedactor $redactor)
    {
    }

    /** A new token of one spawn call. It starts with the run id, so events can be told apart per run. */
    public function newToken(string $runId): string
    {
        return $runId.'.'.Str::uuid();
    }

    public function eventId(string $token, string $agentId): string
    {
        return $token.':'.$agentId;
    }

    public function start(ConversationState $state, string $token, SubagentTask $task): void
    {
        $limit = (int) config('minepilot.tool_activity_io_max_chars');
        $state->activity[] = new ActivityEvent(
            id: $this->eventId($token, $task->agentId),
            agentId: $task->agentId,
            parentAgentId: self::PARENT_AGENT_ID,
            type: ActivityType::Subagent,
            title: __('minepilot::agents.activity.title', ['label' => Str::limit($task->roleLabel, $limit)]),
            status: ActivityStatus::Running,
            startedAt: $this->clock->now(),
            input: Str::limit($this->redactor->redactText($task->instructions), $limit),
        );
    }

    /** Finishes the event once; a second call or a missing event changes nothing. */
    public function finish(ConversationState $state, string $eventId, ActivityStatus $status, ?string $output = null): void
    {
        foreach ($state->activity as $index => $event) {
            if ($event->id === $eventId && ! $event->status->isFinished()) {
                $state->activity[$index] = $event->finish($status, $this->clock->now(), $output);
            }
        }
    }

    public function find(ConversationState $state, string $eventId): ?ActivityEvent
    {
        foreach ($state->activity as $event) {
            if ($event->id === $eventId) {
                return $event;
            }
        }

        return null;
    }

    /**
     * True while a subagent event OF THE CURRENT RUN is still running. Events of an older run (after Stop and a
     * new message) never block the new run: their token starts with another run id.
     */
    public function hasRunning(ConversationState $state): bool
    {
        foreach ($state->activity as $event) {
            if ($event->type === ActivityType::Subagent && ! $event->status->isFinished() && str_starts_with($event->id, $state->runId.'.')) {
                return true;
            }
        }

        return false;
    }

    /** Closes every unfinished subagent event of an older run as cancelled (called when a new run starts). */
    public function cancelUnfinished(ConversationState $state): void
    {
        foreach ($state->activity as $event) {
            if ($event->type === ActivityType::Subagent && ! $event->status->isFinished()) {
                $this->finish($state, $event->id, ActivityStatus::Cancelled);
            }
        }
    }

    /** Removes the events of one token (a spawn whose jobs could not be queued). */
    public function forget(ConversationState $state, string $token): void
    {
        $state->activity = array_values(array_filter(
            $state->activity,
            fn (ActivityEvent $event): bool => ! str_starts_with($event->id, $token.':'),
        ));
    }

    /** Number of subagent events so far; used to number new agents `sub-<n>` without collisions. */
    public function count(ConversationState $state): int
    {
        return count(array_filter($state->activity, static fn (ActivityEvent $e): bool => $e->type === ActivityType::Subagent));
    }
}
