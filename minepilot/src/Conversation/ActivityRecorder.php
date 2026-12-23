<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation;

use MinePilot\Agents\ActivityEvents;
use MinePilot\Agents\RunRef;
use MinePilot\Ai\Dto\Usage;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;

/**
 * Writes the activity events of one agent into the stored conversation: start, then finish or fail.
 * Input and output are redacted and cut by ActivityEvents. A late writer never resurrects a deleted
 * conversation (updateIfExists) and never writes into a newer run (RunRef::matches). Never throws for
 * those two cases; it returns null/false instead.
 */
final class ActivityRecorder
{
    public function __construct(private readonly ConversationStore $store, private readonly ActivityEvents $events)
    {
    }

    /** Adds a running event. Returns its id, or null when the conversation or run is gone. */
    public function start(RunRef $ref, ActivityType $type, string $title, ?string $input = null): ?string
    {
        $event = $this->events->started($ref, $type, $title, $input);
        $stored = false;

        $this->store->updateIfExists($ref->userId, $ref->serverId, function (ConversationState $state) use ($ref, $event, &$stored): void {
            if ($ref->matches($state)) {
                $state->activity[] = $event;
                $stored = true;
            }
        });

        return $stored ? $event->id : null;
    }

    /** Finishes a running event as completed (or another finished status). False when nothing changed. */
    public function finish(
        RunRef $ref,
        string $eventId,
        ?string $output = null,
        ?Usage $usage = null,
        ActivityStatus $status = ActivityStatus::Completed,
    ): bool {
        return $this->close($ref, $eventId, $status, $output, $usage);
    }

    /** Finishes a running event as failed; the message is redacted and stored as its output. */
    public function fail(RunRef $ref, string $eventId, string $message): bool
    {
        return $this->close($ref, $eventId, ActivityStatus::Failed, $message, null);
    }

    private function close(RunRef $ref, string $eventId, ActivityStatus $status, ?string $output, ?Usage $usage): bool
    {
        $closed = false;

        $this->store->updateIfExists($ref->userId, $ref->serverId, function (ConversationState $state) use ($ref, $eventId, $status, $output, $usage, &$closed): void {
            if (! $ref->matches($state)) {
                return;
            }

            foreach ($state->activity as $event) {
                if ($event->id === $eventId && ! $event->status->isFinished()) {
                    $this->events->replace($state, $this->events->finished($event, $status, $output, $usage));
                    $closed = true;

                    return;
                }
            }
        });

        return $closed;
    }
}
