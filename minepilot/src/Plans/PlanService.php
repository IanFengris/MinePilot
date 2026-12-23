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
use MinePilot\Conversation\Exclusions;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Enums\PlanStatus;
use MinePilot\Enums\StepType;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Plans\Contracts\PlanReviewer;
use MinePilot\Plans\Contracts\StepPreview;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Support\Clock;

/**
 * Creates plans from AI proposals (plan 8.4 steps 1-5) and moves open plans to superseded/cancelled.
 * Every state change is bound to a conversation id + run id (decision 7). Never executes a step.
 */
final class PlanService
{
    /** Terminal plans kept in the conversation state; older ones are dropped. */
    private const DEFAULT_HISTORY = 20;

    public function __construct(
        private readonly PlanProposalParser $parser,
        private readonly PlanStepChecker $checker,
        private readonly BackupStepInserter $backups,
        private readonly PlanHasher $hasher,
        private readonly ConversationStore $store,
        private readonly Clock $clock,
        private readonly ?PlanReviewer $reviewer = null,
    ) {
    }

    /**
     * @param  array<string, mixed>  $proposal raw propose_plan arguments
     *
     * @throws MinePilotException any step problem, missing permission, stale conversation or non-Agent mode
     */
    public function createFromProposal(User $user, Server $server, array $proposal, ConversationRef $ref): Plan
    {
        $parsed = $this->parser->parse($proposal);
        $this->assertRestoreAlone($parsed->steps);

        $this->checker->assertDistinctPaths($parsed->steps);
        // Cheap early refusal, before any file is read for a preview; checked again inside the lock below.
        $known = $this->store->get($user->id, $server->id)->exclusions ?? [];
        $this->checker->assertNotExcluded($parsed->steps, Exclusions::merge($known, $parsed->exclusions));

        $steps = [];
        foreach ($this->backups->insert($parsed->steps, $server, $parsed->title) as $step) {
            $steps[] = $this->checker->check($user, $server, $step);
        }
        // Folder targets and install paths need the server, so this runs outside the lock (PlanExecutor checks again).
        $this->checker->assertNotExcluded($steps, Exclusions::merge($known, $parsed->exclusions), $server);

        $plan = new Plan(
            (string) Str::uuid(),
            $parsed->title,
            $steps,
            $parsed->exclusions,
            PlanStatus::AwaitingApproval,
            '',
            [],
            $user->id,
            $this->clock->now()
        );
        $plan = $plan->withHash($this->hasher->hash($plan))->withReviewerNotes($this->reviewNotes($this->forReviewer($plan, $user, $server, $ref), $user));

        $saved = $this->store->updateIfExists($user->id, $server->id, function (ConversationState $state) use ($ref, $plan, $parsed): void {
            $this->assertCurrent($state, $ref);
            if (! $state->mode->canPropose()) {
                throw new InvalidPlan('not_agent_mode');
            }
            // The exclusions of the plan become conversation state, so they outlive the plan and any compaction.
            $state->exclusions = Exclusions::merge($state->exclusions, $parsed->exclusions);
            if (array_diff(array_filter(array_map(trim(...), $parsed->exclusions)), $state->exclusions) !== []) {
                throw new InvalidPlan('exclusions_full'); // the plan card would promise a protection that is not stored
            }
            $this->checker->assertNotExcluded($parsed->steps, $state->exclusions);
            $this->moveOpen($state, PlanStatus::Superseded);
            $state->plans[$plan->id] = $plan;
            $this->prune($state);
        });
        if ($saved === null) {
            throw new InvalidPlan('stale_conversation');
        }

        return $plan;
    }

    /**
     * The user's own "do not touch" list (paths or globs): replaces the stored exclusions, de-duplicated and capped.
     *
     * @param  list<string>  $exclusions
     * @return int number of exclusions stored; 0 when the reference is stale
     */
    public function setExclusions(User $user, Server $server, ConversationRef $ref, array $exclusions): int
    {
        $count = 0;
        $this->changeExclusions($user, $server, $ref, static function () use ($exclusions, &$count): array {
            $merged = Exclusions::merge([], $exclusions);
            $count = count($merged);

            return $merged;
        });

        return $count;
    }

    /**
     * Changes the stored list under the conversation lock, so nothing a running plan proposal adds gets lost.
     *
     * @param  \Closure(list<string>): list<string>  $change
     * @return bool false when the reference is stale
     */
    public function changeExclusions(User $user, Server $server, ConversationRef $ref, \Closure $change): bool
    {
        try {
            return $this->store->updateIfExists($user->id, $server->id, function (ConversationState $state) use ($ref, $change): void {
                $this->assertCurrent($state, $ref);
                $state->exclusions = Exclusions::merge([], $change($state->exclusions));
            }) !== null;
        } catch (InvalidPlan) {
            return false;
        }
    }

    /** @return int number of plans superseded; 0 when the reference is stale */
    public function supersedeOpenPlans(User $user, Server $server, ConversationRef $ref): int
    {
        return $this->transition($user, $server, $ref, PlanStatus::Superseded);
    }

    /** @return int number of plans cancelled; 0 when the reference is stale */
    public function cancelOpenPlans(User $user, Server $server, ConversationRef $ref): int
    {
        return $this->transition($user, $server, $ref, PlanStatus::Cancelled);
    }

    private function transition(User $user, Server $server, ConversationRef $ref, PlanStatus $to): int
    {
        $count = 0;
        try {
            $this->store->update($user->id, $server->id, function (ConversationState $state) use ($ref, $to, &$count): void {
                $this->assertCurrent($state, $ref);
                $count = $this->moveOpen($state, $to);
            });
        } catch (InvalidPlan) {
            // A stale caller (late job, old tab) must not touch a newer conversation; throwing keeps the store unchanged.
            return 0;
        }

        return $count;
    }

    private function moveOpen(ConversationState $state, PlanStatus $to): int
    {
        $count = 0;
        foreach ($state->plans as $id => $plan) {
            if ($plan->status->isOpen()) {
                $state->plans[$id] = $plan->withStatus($to);
                $count++;
            }
        }

        return $count;
    }

    private function assertCurrent(ConversationState $state, ConversationRef $ref): void
    {
        if (! $ref->matches($state)) {
            throw new InvalidPlan('stale_conversation');
        }
    }

    /** @param list<PlanStep> $steps */
    private function assertRestoreAlone(array $steps): void
    {
        foreach ($steps as $step) {
            if ($step->type === StepType::BackupRestore && count($steps) > 1) {
                throw new InvalidPlan('restore_must_be_alone');
            }
        }
    }

    /**
     * SECURITY: a file_write diff holds the old file content, so the AI reviewer only gets it for files the
     * user granted read access to. The stored plan (the user's card) keeps the full diff.
     */
    private function forReviewer(Plan $plan, User $user, Server $server, ConversationRef $ref): Plan
    {
        $state = $this->store->get($user->id, $server->id);
        if ($state !== null && ! $ref->matches($state)) {
            $state = null;
        }

        return $plan->withSteps(array_map(static function (PlanStep $step) use ($state): PlanStep {
            $preview = $step->preview;
            if ($step->type !== StepType::FileWrite || $preview?->diff === null
                || $state?->hasReadGrant((string) ($step->params['path'] ?? ''))) {
                return $step;
            }

            return $step->withPreview(new StepPreview($preview->summary, __('minepilot::plans.reviewer.diff_withheld'), $preview->baseSha256));
        }, $plan->steps));
    }

    /** @return list<string> */
    private function reviewNotes(Plan $plan, User $user): array
    {
        if ($this->reviewer === null) {
            return [];
        }

        try {
            $result = $this->reviewer->review($plan, $user);
        } catch (MinePilotException) {
            return [__('minepilot::plans.reviewer.unavailable')];
        }

        $notes = array_values(array_map('strval', $result['notes']));
        $verdict = $result['verdict'];
        if ($verdict !== PlanReviewer::VERDICT_OK && $verdict !== PlanReviewer::VERDICT_CONCERNS) {
            $notes[] = __('minepilot::plans.reviewer.unknown_verdict');
        } elseif ($verdict === PlanReviewer::VERDICT_CONCERNS && $notes === []) {
            $notes[] = __('minepilot::plans.reviewer.concerns_without_notes');
        }

        return $notes;
    }

    private function prune(ConversationState $state): void
    {
        $limit = (int) config('minepilot.plan_history_limit', self::DEFAULT_HISTORY);
        foreach ($state->plans as $id => $plan) {
            if (count($state->plans) <= $limit) {
                return;
            }
            if ($plan->status->isTerminal()) {
                unset($state->plans[$id]);
            }
        }
    }
}
