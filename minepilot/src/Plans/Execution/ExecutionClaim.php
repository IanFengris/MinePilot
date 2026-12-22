<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\Execution;

use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Enums\PlanStatus;
use MinePilot\Enums\RunStatus;
use MinePilot\Plans\Plan;

/**
 * Binds a queued job to the stored conversation (plan 8.5 step 2 plus decision 7 and 8).
 * claim() atomically verifies conversation id, run id, plan id, status approved, hash and execution id,
 * and only then marks the plan as executing. A late job that does not match gets null and does nothing.
 */
final class ExecutionClaim
{
    public function __construct(private readonly ConversationStore $store)
    {
    }

    public function claim(ExecutionRequest $request): ?Plan
    {
        // update() would create an empty conversation, so a deleted conversation is checked first.
        if ($this->store->get($request->userId, $request->serverId) === null) {
            return null;
        }

        $claimed = null;
        $this->store->update(
            $request->userId,
            $request->serverId,
            function (ConversationState $state) use ($request, &$claimed): void {
                $key = $this->approvedKey($state, $request);
                if ($key === null) {
                    return;
                }
                if ($state->cancelRequested) {
                    // Stop was pressed before the job started: nothing ran, so close the plan.
                    $state->plans[$key] = $state->plans[$key]->withStatus(PlanStatus::Cancelled);
                    $state->runStatus = RunStatus::Idle;
                    $state->cancelRequested = false;

                    return;
                }
                $state->plans[$key] = $state->plans[$key]->withStatus(PlanStatus::Executing);
                $state->runStatus = RunStatus::Executing;
                $claimed = $state->plans[$key];
            },
        );

        return $claimed;
    }

    /** True while the same conversation and run exist and the user did not press Stop. */
    public function isActive(ExecutionRequest $request): bool
    {
        $state = $this->store->get($request->userId, $request->serverId);

        return $state !== null && $request->matches($state) && ! $state->cancelRequested;
    }

    private function approvedKey(ConversationState $state, ExecutionRequest $request): int|string|null
    {
        if (! $request->matches($state)) {
            return null;
        }

        foreach ($state->plans as $key => $plan) {
            if ($plan->id === $request->planId
                && $plan->status === PlanStatus::Approved
                && hash_equals($plan->hash, $request->planHash)
                && $plan->executionId === $request->executionId) {
                return $key;
            }
        }

        return null;
    }
}
