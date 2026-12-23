<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Log;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\MessageRole;
use MinePilot\Jobs\RunSubagentJob;
use MinePilot\Support\Clock;
use Throwable;

/**
 * Starts the subagents of one spawn_subagents call (flow 8.7) in two steps. start() only registers one running
 * activity event per task and builds the jobs. dispatch() queues them, and ToolRunner calls it only AFTER the
 * events and the placeholder tool message are saved and the counter is set, so a fast worker finds everything.
 * If queueing fails, the events are removed again and the placeholder becomes an error. The main run status is
 * left untouched. Never runs a subagent inline and never gives a subagent more than read access.
 */
final class SubagentRunner
{
    /** Agent ids are this prefix plus a running number: sub-1, sub-2, ... */
    public const AGENT_PREFIX = 'sub-';

    public function __construct(
        private readonly SubagentEvents $events,
        private readonly SubagentCompletion $completion,
        private readonly Dispatcher $bus,
        private readonly ConversationStore $store,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Call with the conversation state of the tool run. Changes only this in-memory state; queues nothing.
     *
     * @param  list<array{role_label: string, instructions: string, paths_hint: list<string>}>  $specs
     */
    public function start(ConversationState $state, array $specs): SubagentLaunch
    {
        $ref = SubagentRunRef::fromState($state);
        $token = $this->events->newToken($state->runId);
        $number = $this->events->count($state);

        $tasks = [];
        foreach ($specs as $spec) {
            $task = new SubagentTask(self::AGENT_PREFIX.(++$number), $spec['role_label'], $spec['instructions'], $spec['paths_hint']);
            $this->events->start($state, $token, $task);
            $tasks[] = $task;
        }
        $agentIds = array_map(static fn (SubagentTask $task): string => $task->agentId, $tasks);
        $jobs = array_map(
            static fn (SubagentTask $task): RunSubagentJob => new RunSubagentJob($ref->userId, $ref->serverId, $ref->conversationId, $ref->runId, $token, $task, $agentIds),
            $tasks,
        );

        return new SubagentLaunch($ref, $token, $agentIds, $jobs);
    }

    /** Sets the counter, then queues the jobs. Never throws: a failure rolls the spawn back. */
    public function dispatch(SubagentLaunch $launch): void
    {
        try {
            $this->completion->begin($launch->ref, $launch->token, count($launch->jobs));
            foreach ($launch->jobs as $job) {
                $this->bus->dispatch($job);
            }
        } catch (Throwable $error) {
            Log::channel((string) config('minepilot.log_channel'))->warning('minepilot subagents not queued', [
                'conversation_id' => $launch->ref->conversationId, 'exception' => $error::class,
            ]);
            $this->rollBack($launch);
        }
    }

    /** True while subagents of this run are still working: the orchestrator must not continue the main agent. */
    public function isWaiting(ConversationState $state): bool
    {
        return $this->events->hasRunning($state) || $this->hasPlaceholder($state);
    }

    /** The reports of this run were not delivered yet: the placeholder still stands in for the tool result. */
    private function hasPlaceholder(ConversationState $state): bool
    {
        $marker = SubagentMarkers::running($state->runId.'.');
        $marker = substr($marker, 0, -1); // the marker of any token of this run: "[subagents:running:<runId>."
        foreach (array_reverse($state->messages) as $message) {
            if ($message->role === MessageRole::Tool && str_contains($message->text, $marker)) {
                return true;
            }
        }

        return false;
    }

    /** Removes the running events and turns the placeholder into an error the AI can read. Jobs already queued find no counter and exit. */
    private function rollBack(SubagentLaunch $launch): void
    {
        $this->completion->forget($launch->ref, $launch->token);
        $marker = SubagentMarkers::running($launch->token);

        try {
            $this->store->updateIfExists($launch->ref->userId, $launch->ref->serverId, function (ConversationState $state) use ($launch, $marker): void {
                $launch->ref->assertCurrent($state);
                $this->events->forget($state, $launch->token);
                foreach ($state->messages as $index => $message) {
                    if ($message->role === MessageRole::Tool && str_contains($message->text, $marker)) {
                        $state->messages[$index] = new StoredMessage(
                            $message->id,
                            MessageRole::Tool,
                            __('minepilot::agents.errors.not_started'),
                            $this->clock->now(),
                            toolCallId: $message->toolCallId,
                            agentId: $message->agentId,
                        );
                    }
                }
            });
        } catch (Throwable) {
            // The run was replaced or the conversation is gone: nothing is left to repair.
        }
    }
}
