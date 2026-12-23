<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use Illuminate\Contracts\Bus\Dispatcher;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Jobs\RunAgentStepJob;

/**
 * Queues the next RunAgentStepJob of the main agent for exactly the run and step number stored right now.
 * Only queues; it never runs the agent inline and never changes the conversation.
 */
final class AgentStepDispatcher
{
    public function __construct(private readonly Dispatcher $bus, private readonly ConversationStore $store)
    {
    }

    /** @param ConversationState $state the state as just saved by the caller */
    public function dispatchFor(ConversationState $state): void
    {
        $this->bus->dispatch(new RunAgentStepJob(
            $state->userId,
            $state->serverId,
            $state->id,
            $state->runId,
            RunRef::MAIN,
            $state->stepCounter,
        ));
    }

    /**
     * Queues the follow-up step after a Continue, unless the conversation moved on meanwhile. A pending Stop
     * still gets its step: that step is the one that closes the run.
     */
    public function next(RunRef $ref): void
    {
        $state = $this->store->get($ref->userId, $ref->serverId);

        if ($state !== null && $ref->matches($state)) {
            $this->dispatchFor($state);
        }
    }
}
