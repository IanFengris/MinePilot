<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Chat;

use App\Models\Server;
use App\Models\User;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use MinePilot\Agents\AgentStepDispatcher;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\PendingType;
use MinePilot\Enums\PlanStatus;
use MinePilot\Enums\RunStatus;
use MinePilot\Exceptions\StalePendingAnswer;
use MinePilot\Jobs\ExecutePlanJob;
use MinePilot\Plans\ApprovalService;
use MinePilot\Plans\ConversationRef;
use MinePilot\Plans\Plan;
use MinePilot\Plans\PlanStepChecker;
use MinePilot\Support\Clock;
use MinePilot\Tools\Flow\ProposePlanTool;
use Throwable;

/**
 * Approve and reject a plan (flow 8.4 step 8). The checks live in ApprovalService (user, server, status, hash,
 * permissions, mode, single use); this class only afterwards answers the AI's propose_plan call and queues the
 * work: ExecutePlanJob with all seven ids after an approval, or the next agent step after a rejection.
 */
final class PlanApprovals
{
    public function __construct(
        private readonly ApprovalService $approvals,
        private readonly ConversationStore $store,
        private readonly PendingReplies $replies,
        private readonly Dispatcher $bus,
        private readonly AgentStepDispatcher $dispatcher,
        private readonly Clock $clock,
        private readonly PlanStepChecker $checker,
    ) {
    }

    /**
     * @throws \MinePilot\Exceptions\PlanNotApprovable|\MinePilot\Exceptions\PlanHashMismatch|\MinePilot\Exceptions\AccessDenied
     */
    public function approve(User $user, Server $server, ConversationRef $ref, string $planId, string $hash): void
    {
        // The user may have excluded a path after the plan was proposed.
        $current = $this->store->get($user->id, $server->id);
        $this->checker->assertNotExcluded($current?->plans[$planId]?->steps ?? [], $current?->exclusions ?? []);

        $plan = $this->approvals->approve($user, $server, $ref, $planId, $hash);

        $state = $this->store->updateIfExists($user->id, $server->id, function (ConversationState $state) use ($ref, $plan): void {
            if (! $ref->matches($state)) {
                throw new StalePendingAnswer();
            }
            $this->closePlanQuestion($state, $plan, __('minepilot::chat.replies.plan_approved'));
            $state->runStatus = RunStatus::Executing;
        });

        if ($state === null) {
            return; // the conversation was deleted meanwhile: there is nothing left to execute
        }

        $this->queueExecution($user, $server, $state, $plan);
    }

    /** An approved plan must always have a job: if queueing fails, the plan is failed and the user is told. */
    private function queueExecution(User $user, Server $server, ConversationState $state, Plan $plan): void
    {
        try {
            $this->bus->dispatch(new ExecutePlanJob(
                $user->id,
                $server->id,
                $state->id,
                $state->runId,
                $plan->id,
                $plan->hash,
                (string) $plan->executionId,
            ));
        } catch (Throwable $error) {
            Log::channel((string) config('minepilot.log_channel'))->error('minepilot execution not queued', [
                'conversation_id' => $state->id, 'exception' => $error::class,
            ]);
            $this->failExecution($user, $server, ConversationRef::of($state), $plan);
        }
    }

    private function failExecution(User $user, Server $server, ConversationRef $ref, Plan $plan): void
    {
        $message = new StoredMessage((string) Str::uuid(), MessageRole::Assistant, __('minepilot::chat.errors.dispatch_failed'), $this->clock->now());

        $this->store->updateIfExists($user->id, $server->id, static function (ConversationState $state) use ($ref, $plan, $message): void {
            if (! $ref->matches($state)) {
                return;
            }
            $state->plans[$plan->id] = $plan->withStatus(PlanStatus::Failed);
            $state->messages[] = $message;
            $state->runStatus = RunStatus::Failed;
            $state->cancelRequested = false;
        });
    }

    /** @throws \MinePilot\Exceptions\PlanNotApprovable */
    public function reject(User $user, Server $server, ConversationRef $ref, string $planId): void
    {
        $plan = $this->approvals->reject($user, $server, $ref, $planId);

        $state = $this->store->updateIfExists($user->id, $server->id, function (ConversationState $state) use ($ref, $plan): void {
            if (! $ref->matches($state)) {
                throw new StalePendingAnswer();
            }
            $this->closePlanQuestion($state, $plan, __('minepilot::chat.replies.plan_rejected'));
            $state->runStatus = RunStatus::Running;
        });

        if ($state !== null) {
            $this->dispatcher->dispatchFor($state);
        }
    }

    /** Answers the propose_plan call, but only when the open question really is about this plan. */
    private function closePlanQuestion(ConversationState $state, Plan $plan, string $text): void
    {
        $pending = $state->pending;
        if ($pending !== null && $pending->type === PendingType::Plan
            && ($pending->payload[ProposePlanTool::PAYLOAD_PLAN_ID] ?? null) === $plan->id) {
            $this->replies->resolve($state, $text);
        }
    }
}
