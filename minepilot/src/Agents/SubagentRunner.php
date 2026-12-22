<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use MinePilot\Conversation\ConversationState;
use MinePilot\Jobs\RunSubagentJob;

/**
 * Starts the subagents of one spawn_subagents call (flow 8.7 steps 2-3): registers one running activity
 * event per task and dispatches ONE batch of RunSubagentJob. The batch's finally callback
 * (SubagentBatchFinished) later delivers the merged reports. The main run status is left untouched.
 * Never runs a subagent inline and never gives a subagent more than read access.
 */
final class SubagentRunner
{
    /** Agent ids are this prefix plus a running number: sub-1, sub-2, ... */
    public const AGENT_PREFIX = 'sub-';

    public function __construct(private readonly SubagentEvents $events)
    {
    }

    /**
     * Must be called with the conversation state inside ConversationStore::update(), so the running
     * events are saved together with the assistant's tool call.
     *
     * @param  list<array{role_label: string, instructions: string, paths_hint: list<string>}>  $specs
     */
    public function start(ConversationState $state, array $specs): SubagentLaunch
    {
        $ref = SubagentRunRef::fromState($state);
        $token = (string) Str::uuid();
        $number = $this->events->count($state);

        $jobs = [];
        $agentIds = [];
        foreach ($specs as $spec) {
            $task = new SubagentTask(self::AGENT_PREFIX.(++$number), $spec['role_label'], $spec['instructions'], $spec['paths_hint']);
            $this->events->start($state, $token, $task);
            $agentIds[] = $task->agentId;
            $jobs[] = new RunSubagentJob($ref->userId, $ref->serverId, $ref->conversationId, $ref->runId, $token, $task);
        }

        // allowFailures: one crashed subagent must not cancel the others; its report says "failed".
        Bus::batch($jobs)
            ->allowFailures()
            ->onQueue((string) config('minepilot.queue'))
            ->finally(new SubagentBatchFinished($ref, $token, $agentIds))
            ->dispatch();

        return new SubagentLaunch($token, $agentIds);
    }

    /** True while subagents of this run are still working: the orchestrator must not continue the main agent. */
    public function isWaiting(ConversationState $state): bool
    {
        return $this->events->hasRunning($state);
    }
}
