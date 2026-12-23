<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Activity;

use MinePilot\Agents\RunRef;
use MinePilot\Conversation\ActivityEvent;
use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;

/**
 * Builds the agent tree (main agent and its subagents, pre-order, with depth) from the recorded events.
 * Nothing is invented: an agent appears only if an event or a subagent event names it.
 */
final class ActivityTree
{
    public function __construct(private readonly AgentLabels $labels)
    {
    }

    /** @return list<AgentNode> */
    public function build(ConversationState $state): array
    {
        if ($state->activity === []) {
            return [];
        }

        $byAgent = [RunRef::MAIN => []];
        $parents = [];
        foreach ($state->activity as $event) {
            $byAgent[$event->agentId][] = $event;
            if ($event->parentAgentId !== null) {
                $parents[$event->agentId] ??= $event->parentAgentId;
            }
        }

        $labels = $this->labels->forState($state);
        $nodes = [];
        foreach ($this->order($byAgent, $parents) as [$agentId, $depth]) {
            $nodes[] = $this->node($agentId, $depth, $byAgent[$agentId], $this->labels->resolve($labels, $agentId));
        }

        return $nodes;
    }

    /**
     * @param  array<string, list<ActivityEvent>>  $byAgent
     * @param  array<string, string>  $parents
     * @return list<array{string, int}>
     */
    private function order(array $byAgent, array $parents): array
    {
        $ordered = [];
        $visit = function (string $agentId, int $depth) use (&$visit, &$ordered, $byAgent, $parents): void {
            $ordered[] = [$agentId, $depth];
            foreach (array_keys($byAgent) as $child) {
                if (($parents[$child] ?? null) === $agentId && $child !== $agentId) {
                    $visit($child, $depth + 1);
                }
            }
        };

        foreach (array_keys($byAgent) as $agentId) {
            $parent = $parents[$agentId] ?? null;
            if ($parent === null || ! isset($byAgent[$parent])) {
                $visit($agentId, 0);
            }
        }

        return $ordered;
    }

    /** @param list<ActivityEvent> $events */
    private function node(string $agentId, int $depth, array $events, string $label): AgentNode
    {
        $own = $this->ownEvent($agentId, $events);
        $failed = count(array_filter($events, static fn (ActivityEvent $e): bool => $e->status === ActivityStatus::Failed));

        return new AgentNode(
            $agentId,
            $label,
            $depth,
            $own->status ?? $this->status($events),
            $own !== null ? $own->durationMs() : $this->duration($events),
            count($events),
            $failed,
        );
    }

    /**
     * The subagent's own lifecycle event (type Subagent), if the agent has one.
     *
     * @param  list<ActivityEvent>  $events
     */
    private function ownEvent(string $agentId, array $events): ?ActivityEvent
    {
        foreach ($events as $event) {
            if ($event->type === ActivityType::Subagent && $event->agentId === $agentId) {
                return $event;
            }
        }

        return null;
    }

    /** @param list<ActivityEvent> $events */
    private function status(array $events): ActivityStatus
    {
        foreach ($events as $event) {
            if (! $event->status->isFinished()) {
                return ActivityStatus::Running;
            }
        }
        foreach ($events as $event) {
            if ($event->type === ActivityType::Error) {
                return ActivityStatus::Failed;
            }
            if ($event->type === ActivityType::Stopped) {
                return ActivityStatus::Cancelled;
            }
        }

        return ActivityStatus::Completed;
    }

    /**
     * Null while something still runs or when there are no events.
     *
     * @param  list<ActivityEvent>  $events
     */
    private function duration(array $events): ?int
    {
        if ($events === [] || $this->status($events) === ActivityStatus::Running) {
            return null;
        }

        $start = min(array_map(static fn (ActivityEvent $e): int => $e->startedAt->getTimestampMs(), $events));
        $end = max(array_map(static fn (ActivityEvent $e): int => ($e->endedAt ?? $e->startedAt)->getTimestampMs(), $events));

        return max(0, $end - $start);
    }
}
