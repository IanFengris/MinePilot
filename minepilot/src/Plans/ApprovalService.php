<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Str;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Enums\PlanStatus;
use MinePilot\Exceptions\PlanHashMismatch;
use MinePilot\Exceptions\PlanNotApprovable;

/**
 * Approves or rejects a plan exactly as plan 8.4 step 8. Approval is single-use, bound to user, server,
 * conversation id, run id and the recomputed plan hash, and creates the unique execution id. All checks
 * run inside the conversation lock, so a double click can approve only once. It does NOT dispatch jobs
 * (ChatService does) and never touches the server.
 */
final class ApprovalService
{
    public function __construct(
        private readonly ConversationStore $store,
        private readonly PlanHasher $hasher,
        private readonly StepHandlerRegistry $handlers,
        private readonly StepAccessChecker $access,
    ) {
    }

    /**
     * @param  (callable(ConversationState, Plan): void)|null  $alongside  saved in the same write as the approval, so neither can exist alone
     * @return Plan the approved plan, with its new execution id
     *
     * @throws PlanNotApprovable|PlanHashMismatch|\MinePilot\Exceptions\AccessDenied
     */
    public function approve(User $user, Server $server, ConversationRef $ref, string $planId, string $hash, ?callable $alongside = null): Plan
    {
        $approved = null;

        $this->store->update($user->id, $server->id, function (ConversationState $state) use ($user, $server, $ref, $planId, $hash, $alongside, &$approved): void {
            $plan = $this->openPlanFor($state, $user, $ref, $planId);
            if (! $state->mode->canPropose()) {
                throw new PlanNotApprovable(__('minepilot::plans.not_approvable.ask_mode'));
            }

            // SECURITY: the hash must match what the user saw AND what the plan holds now.
            $current = $this->hasher->hash($plan);
            if (! hash_equals($current, $hash) || ! hash_equals($current, $plan->hash)) {
                throw new PlanHashMismatch();
            }

            foreach ($plan->steps as $step) {
                $this->access->assert($user, $server, $step, $this->handlers->get($step->type));
            }

            $approved = $plan->withStatus(PlanStatus::Approved)->withExecutionId((string) Str::uuid());
            $state->plans[$plan->id] = $approved;
            if ($alongside !== null) {
                $alongside($state, $approved);
            }
        });

        /** @var Plan $approved */
        return $approved;
    }

    /**
     * @param  (callable(ConversationState, Plan): void)|null  $alongside  saved in the same write as the rejection
     *
     * @throws PlanNotApprovable
     */
    public function reject(User $user, Server $server, ConversationRef $ref, string $planId, ?callable $alongside = null): Plan
    {
        $rejected = null;

        $this->store->update($user->id, $server->id, function (ConversationState $state) use ($user, $ref, $planId, $alongside, &$rejected): void {
            $rejected = $this->openPlanFor($state, $user, $ref, $planId)->withStatus(PlanStatus::Rejected);
            $state->plans[$planId] = $rejected;
            if ($alongside !== null) {
                $alongside($state, $rejected);
            }
        });

        /** @var Plan $rejected */
        return $rejected;
    }

    /** @throws PlanNotApprovable unless the plan exists, is the user's, is open and the conversation is current */
    private function openPlanFor(ConversationState $state, User $user, ConversationRef $ref, string $planId): Plan
    {
        if (! $ref->matches($state)) {
            throw new PlanNotApprovable(__('minepilot::plans.not_approvable.stale_conversation'));
        }
        $plan = $state->plans[$planId] ?? throw new PlanNotApprovable(__('minepilot::plans.not_approvable.no_plan'));

        if ($plan->createdBy !== $user->id || $state->userId !== $user->id) {
            throw new PlanNotApprovable(__('minepilot::plans.not_approvable.other_user'));
        }
        if ($plan->status !== PlanStatus::AwaitingApproval) {
            throw new PlanNotApprovable(__('minepilot::plans.not_approvable.not_open'));
        }

        return $plan;
    }
}
