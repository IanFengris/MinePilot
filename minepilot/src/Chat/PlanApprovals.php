<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Chat;

use App\Models\Server;
use App\Models\User;
use Illuminate\Contracts\Bus\Dispatcher;
use MinePilot\Agents\AgentStepDispatcher;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Enums\PendingType;
use MinePilot\Enums\RunStatus;
use MinePilot\Exceptions\StalePendingAnswer;
use MinePilot\Jobs\ExecutePlanJob;
use MinePilot\Plans\ApprovalService;
use MinePilot\Plans\ConversationRef;
use MinePilot\Plans\Plan;
use MinePilot\Tools\Flow\ProposePlanTool;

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
    ) {
    }

    /**
     * @throws \MinePilot\Exceptions\PlanNotApprovable|\MinePilot\Exceptions\PlanHashMismatch|\MinePilot\Exceptions\AccessDenied
     */
    public function approve(User $user, Server $server, ConversationRef $ref, string $planId, string $hash): void
    {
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

        $this->bus->dispatch(new ExecutePlanJob(
            $user->id,
            $server->id,
            $state->id,
            $state->runId,
            $plan->id,
            $plan->hash,
            (string) $plan->executionId,
        ));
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
