<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use MinePilot\Ai\Dto\ToolCall;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\PendingInteraction;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\AgentRole;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\PendingType;
use MinePilot\Enums\RunStatus;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Plans\ConversationRef;
use MinePilot\Plans\PlanService;
use MinePilot\Security\SecretRedactor;
use MinePilot\Support\Clock;
use MinePilot\Tools\Flow\ProposePlanTool;
use MinePilot\Tools\Flow\SpawnSubagentsTool;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolResult;
use Throwable;

/**
 * Runs the tool calls of one AI answer in order (flow 8.2 step 8): availability is checked by ToolGate, the
 * result becomes a tool message and the activity events the tool produced are saved. A tool that returns a
 * pending interaction pauses the turn; the remaining calls get a "not run" result so the message list stays
 * valid. Tools run OUTSIDE any store lock (PlanService takes its own). Never mutates the server.
 */
final class ToolRunner
{
    public function __construct(
        private readonly RunGuard $guard,
        private readonly ToolGate $gate,
        private readonly SubagentRunner $subagents,
        private readonly PlanService $plans,
        private readonly Transcript $transcript,
        private readonly SecretRedactor $redactor,
        private readonly RunFinisher $finisher,
        private readonly RunNotifier $notifier,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @param  list<ToolCall>  $calls
     *
     * @throws StaleAgentRun
     */
    public function runAll(RunRef $ref, User $user, Server $server, AgentRole $role, array $calls): StepOutcome
    {
        foreach ($calls as $index => $call) {
            $state = $this->guard->current($ref) ?? throw new StaleAgentRun();

            if ($state->cancelRequested) {
                $this->reply($ref, array_slice($calls, $index), __('minepilot::chat.tools.skipped_stopped'));
                $this->finisher->stopped($ref);

                return StepOutcome::Stopped;
            }
            $outcome = $this->runOne($ref, $user, $server, $role, $state, $call, array_slice($calls, $index + 1));
            if ($outcome === StepOutcome::Continue) {
                // Subagents were started: the other calls are already answered, nothing else may run (R-4 B2).
                return $this->afterAll($ref);
            }
            if ($outcome === StepOutcome::Stopped) {
                // Stop landed while this tool ran (S3): nothing may pause the run or wait for the user.
                $this->reply($ref, array_slice($calls, $index + 1), __('minepilot::chat.tools.skipped_stopped'));
                $this->finisher->stopped($ref);

                return StepOutcome::Stopped;
            }
            if ($outcome === StepOutcome::Waiting) {
                $this->reply($ref, array_slice($calls, $index + 1), __('minepilot::chat.tools.skipped_waiting'));

                return StepOutcome::Waiting;
            }
        }

        return $this->afterAll($ref);
    }

    /**
     * Answers every call with the same text instead of running it.
     *
     * @param  list<ToolCall>  $calls
     *
     * @throws StaleAgentRun
     */
    public function skipAll(RunRef $ref, array $calls, string $text): StepOutcome
    {
        $this->reply($ref, $calls, $text);

        return $this->afterAll($ref);
    }

    /**
     * @param  list<ToolCall>  $rest the calls of the same answer that come after this one
     * @return ?StepOutcome Waiting when the tool paused the turn for the user, Stopped when Stop came meanwhile,
     *                      Continue when the tool started subagents and the rest was skipped, else null
     */
    private function runOne(RunRef $ref, User $user, Server $server, AgentRole $role, ConversationState $state, ToolCall $call, array $rest): ?StepOutcome
    {
        $context = new ToolContext($user, $server, $state, $ref->agentId, $role);
        $before = count($state->activity);
        $result = $this->execute($context, $call);
        // Tools such as web search append their own events to the state they were given; save those too.
        $events = array_slice($state->activity, $before);
        $pending = $this->pendingFor($ref, $result, $call);
        $message = $this->message($ref, $call->id, $pending === null ? $result->forAi : __('minepilot::chat.tools.skipped_stopped'));

        // A question for the user must never coexist with running subagents: their reports would have no place
        // to go and the run would wait for ever (R-4 B2).
        $spawned = $ref->isMain() && $call->name === SpawnSubagentsTool::NAME && $result->afterSave !== null;
        $skipped = $spawned ? array_map(
            fn (ToolCall $next): StoredMessage => $this->message($ref, $next->id, __('minepilot::chat.tools.skipped_waiting')),
            $rest,
        ) : [];

        $stopped = false;
        $closed = false;
        $saved = $this->guard->mutate($ref, function (ConversationState $saved) use ($ref, $call, $events, $message, $pending, $skipped, &$stopped, &$closed): void {
            foreach ($events as $event) {
                $saved->activity[] = $event;
            }
            // SECURITY (S3): Stop wins over a question the tool wanted to ask; the question is never stored.
            if ($pending !== null && $saved->cancelRequested) {
                $stopped = true;
                $this->appendOnce($saved, $ref, $message);

                return;
            }
            // The user switched to Ask right after the plan was saved: it is cancelled, so nobody could answer.
            if ($pending?->type === PendingType::Plan && ($saved->plans[$pending->payload[ProposePlanTool::PAYLOAD_PLAN_ID] ?? ''] ?? null)?->status->isOpen() !== true) {
                $closed = true;
                $this->appendOnce($saved, $ref, $this->message($ref, $call->id, __('minepilot::chat.replies.plan_cancelled')));

                return;
            }
            $this->appendOnce($saved, $ref, $pending === null ? $message : null);
            // Stored together with the placeholder: a fast worker can never deliver in between.
            foreach ($skipped as $reply) {
                $this->appendOnce($saved, $ref, $reply);
            }
            if ($pending !== null) {
                $saved->pending = $pending;
                $saved->runStatus = RunStatus::WaitingForUser;
            }
        });

        if ($stopped) {
            $this->plans->cancelOpenPlans($user, $server, ConversationRef::of($saved));

            return StepOutcome::Stopped;
        }
        $this->afterSave($result, $ref);
        if ($closed) {
            return null;
        }
        if ($pending !== null) {
            $this->notifier->needsApproval($user);

            return StepOutcome::Waiting;
        }

        return $spawned ? StepOutcome::Continue : null;
    }

    /** Runs the work a tool wanted done after its result was stored (for example queueing subagents). */
    private function afterSave(ToolResult $result, RunRef $ref): void
    {
        if ($result->afterSave === null) {
            return;
        }
        try {
            ($result->afterSave)();
        } catch (Throwable $error) {
            Log::channel((string) config('minepilot.log_channel'))->warning('minepilot after-save step failed', [
                'conversation_id' => $ref->conversationId, 'exception' => $error::class,
            ]);
        }
    }

    private function execute(ToolContext $context, ToolCall $call): ToolResult
    {
        try {
            return $this->gate->run($context, $call->name, $call->arguments);
        } catch (MinePilotException $error) {
            return new ToolResult($error->userMessage(), true);
        } catch (Throwable $error) {
            // Ids and the class only: the message could contain file content or a secret (plan 2.5).
            Log::channel((string) config('minepilot.log_channel'))->warning('minepilot tool crashed', [
                'tool' => $call->name, 'exception' => $error::class, 'conversation_id' => $context->state->id,
            ]);

            return new ToolResult(__('minepilot::chat.tools.crashed'), true);
        }
    }

    /** Only the main agent can pause for the user; the pending request remembers the call it answers. */
    private function pendingFor(RunRef $ref, ToolResult $result, ToolCall $call): ?PendingInteraction
    {
        $pending = $result->pending;
        if ($pending === null || ! $ref->isMain()) {
            return null;
        }

        return new PendingInteraction($pending->id, $pending->type, $pending->payload, $pending->createdAt, $call->id);
    }

    /** While subagents of this run work, the main agent must not continue (SubagentRunner::isWaiting). */
    private function afterAll(RunRef $ref): StepOutcome
    {
        $state = $this->guard->current($ref) ?? throw new StaleAgentRun();

        return $ref->isMain() && $this->subagents->isWaiting($state) ? StepOutcome::Waiting : StepOutcome::Continue;
    }

    /** @param list<ToolCall> $calls */
    private function reply(RunRef $ref, array $calls, string $text): void
    {
        if ($calls === []) {
            return;
        }

        $this->guard->mutate($ref, function (ConversationState $state) use ($ref, $calls, $text): void {
            foreach ($calls as $call) {
                $this->appendOnce($state, $ref, $this->message($ref, $call->id, $text));
            }
        });
    }

    /** A background batch may already have delivered the result of this call; never answer a call twice. */
    private function appendOnce(ConversationState $state, RunRef $ref, ?StoredMessage $message): void
    {
        if ($message !== null && ! $this->transcript->hasToolResult($state, $ref->agentId, (string) $message->toolCallId)) {
            $this->transcript->append($state, $message);
        }
    }

    private function message(RunRef $ref, string $callId, string $text): StoredMessage
    {
        return new StoredMessage(
            (string) Str::uuid(),
            MessageRole::Tool,
            $this->redactor->redactText($text),
            $this->clock->now(),
            toolCallId: $callId,
            agentId: $ref->agentId,
        );
    }
}
