<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use Closure;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use MinePilot\Agents\Contracts\SubagentStepper;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\MessageRole;
use MinePilot\Plans\Execution\StaleRun;
use MinePilot\Support\Clock;
use Throwable;

/**
 * The loop of ONE subagent (flow 8.2 with the Subagent role): seeds its message list, then asks the
 * stepper for one round trip at a time until Done, Stopped, Failed, Waiting or the safety cap
 * minepilot.subagent_max_steps. Stops before every step when the conversation, run or cancel flag changed.
 * Never throws; never touches the server.
 */
final class SubagentLoop
{
    public function __construct(
        private readonly ConversationStore $store,
        private readonly SubagentStepper $stepper,
        private readonly SubagentEvents $events,
        private readonly Clock $clock,
    ) {
    }

    /** @param ?Closure $beat called before every step (job heartbeat) */
    public function run(SubagentRunRef $ref, string $token, SubagentTask $task, ?Closure $beat = null): void
    {
        try {
            $this->seed($ref, $task);
            [$status, $note] = $this->loop($ref, $task, $beat);
            $this->finish($ref, $token, $task, $status, $note);
        } catch (StaleRun) {
            // SECURITY: the conversation was stopped, replaced or deleted; leave it exactly as it is.
        } catch (Throwable $error) {
            Log::channel((string) config('minepilot.log_channel'))->warning('minepilot subagent crashed', [
                'agent_id' => $task->agentId, 'conversation_id' => $ref->conversationId, 'exception' => $error::class,
            ]);
            $this->abandon($ref, $token, $task);
        }
    }

    /** Called when the queue killed the job (timeout, crash): the event must not stay "running" forever. */
    public function abandon(SubagentRunRef $ref, string $token, SubagentTask $task): void
    {
        try {
            $this->finish($ref, $token, $task, ActivityStatus::Failed, __('minepilot::agents.errors.crashed'));
        } catch (Throwable) {
            // Nothing left to protect: the conversation is gone or replaced.
        }
    }

    /** @return array{0: ActivityStatus, 1: ?string} */
    private function loop(SubagentRunRef $ref, SubagentTask $task, ?Closure $beat): array
    {
        $max = (int) config('minepilot.subagent_max_steps');
        for ($step = 0; $step < $max; $step++) {
            $state = $this->store->get($ref->userId, $ref->serverId);
            if ($state === null || ! $ref->matches($state)) {
                throw new StaleRun();
            }
            if ($state->cancelRequested) {
                return [ActivityStatus::Cancelled, null];
            }

            if ($beat !== null) {
                $beat();
            }
            $outcome = $this->stepper->step($ref->userId, $ref->serverId, $ref->conversationId, $ref->runId, $task->agentId);
            if ($outcome !== StepOutcome::Continue) {
                return [$this->statusFor($outcome), $outcome === StepOutcome::Failed ? __('minepilot::agents.errors.step_failed') : null];
            }
        }

        return [ActivityStatus::Failed, __('minepilot::agents.errors.step_limit', ['max' => $max])];
    }

    /** Waiting counts as done: the subagent cannot ask the user, so its last text is the report. */
    private function statusFor(StepOutcome $outcome): ActivityStatus
    {
        return match ($outcome) {
            StepOutcome::Stopped => ActivityStatus::Cancelled,
            StepOutcome::Failed => ActivityStatus::Failed,
            default => ActivityStatus::Completed,
        };
    }

    /** Puts the task into state.subagents[agentId] once (a retried job never duplicates it). */
    private function seed(SubagentRunRef $ref, SubagentTask $task): void
    {
        $saved = $this->store->updateIfExists($ref->userId, $ref->serverId, function (ConversationState $state) use ($ref, $task): void {
            $ref->assertCurrent($state);
            if (! isset($state->subagents[$task->agentId])) {
                $state->subagents[$task->agentId] = [new StoredMessage(
                    id: (string) Str::uuid(),
                    role: MessageRole::User,
                    text: $this->taskText($task),
                    createdAt: $this->clock->now(),
                    agentId: $task->agentId,
                )];
            }
        });
        if ($saved === null) {
            throw new StaleRun();
        }
    }

    private function taskText(SubagentTask $task): string
    {
        $text = __('minepilot::agents.task.message', ['label' => $task->roleLabel, 'instructions' => $task->instructions]);
        if ($task->pathsHint !== []) {
            $text .= "\n".__('minepilot::agents.task.paths_hint', ['paths' => implode(', ', $task->pathsHint)]);
        }

        return $text;
    }

    private function finish(SubagentRunRef $ref, string $token, SubagentTask $task, ActivityStatus $status, ?string $note): void
    {
        $saved = $this->store->updateIfExists($ref->userId, $ref->serverId, function (ConversationState $state) use ($ref, $token, $task, $status, $note): void {
            $ref->assertCurrent($state);
            $this->events->finish($state, $this->events->eventId($token, $task->agentId), $status, $note);
        });
        if ($saved === null) {
            throw new StaleRun();
        }
    }
}
