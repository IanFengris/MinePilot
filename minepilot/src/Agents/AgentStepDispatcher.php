<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\RunStatus;
use MinePilot\Jobs\RunAgentStepJob;
use MinePilot\Support\Clock;
use Throwable;

/**
 * Queues the next RunAgentStepJob of the main agent for exactly the run and step number stored right now.
 * Only queues; it never runs the agent inline. When the queue refuses the job, the run ends as "failed" with a
 * message, because nothing else would ever end it.
 */
final class AgentStepDispatcher
{
    public function __construct(private readonly Dispatcher $bus, private readonly ConversationStore $store, private readonly Clock $clock)
    {
    }

    /** @param ConversationState $state the state as just saved by the caller */
    public function dispatchFor(ConversationState $state): void
    {
        try {
            $this->bus->dispatch(new RunAgentStepJob(
                $state->userId,
                $state->serverId,
                $state->id,
                $state->runId,
                RunRef::MAIN,
                $state->stepCounter,
            ));
        } catch (Throwable $error) {
            Log::channel((string) config('minepilot.log_channel'))->error('minepilot step not queued', [
                'conversation_id' => $state->id, 'exception' => $error::class,
            ]);
            $this->failRun($state);
        }
    }

    private function failRun(ConversationState $queued): void
    {
        $message = new StoredMessage((string) Str::uuid(), MessageRole::Assistant, __('minepilot::chat.errors.step_not_queued'), $this->clock->now());

        $this->store->updateIfExists($queued->userId, $queued->serverId, static function (ConversationState $state) use ($queued, $message): void {
            if ($state->id !== $queued->id || $state->runId !== $queued->runId || $state->stepCounter !== $queued->stepCounter || ! $state->runStatus->isBusy()) {
                return;
            }
            $state->messages[] = $message;
            $state->runStatus = RunStatus::Failed;
            $state->cancelRequested = false;
        });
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
