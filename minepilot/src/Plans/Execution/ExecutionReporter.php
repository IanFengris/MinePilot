<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\Execution;

use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;
use MinePilot\Conversation\ActivityEvent;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\RunStatus;
use MinePilot\Jobs\Contracts\ResumesAgent;
use MinePilot\Plans\PlanStep;
use MinePilot\Support\Clock;

/**
 * Writes the visible results of an execution into the conversation: one activity event per step and, at the
 * end, the plan status, a summary message and runStatus idle. Every write checks conversation id and run id,
 * so a late job can never write into a newer conversation.
 */
final class ExecutionReporter
{
    public function __construct(
        private readonly ConversationStore $store,
        private readonly Clock $clock,
        private readonly ResumesAgent $resumes,
    ) {
    }

    public function step(ExecutionRequest $request, PlanStep $step, ActivityStatus $status, CarbonImmutable $startedAt, ?string $output = null): void
    {
        $event = new ActivityEvent(
            (string) Str::uuid(), 'main', null, ActivityType::PlanStep,
            __('minepilot::history.execution.activity_step', ['index' => $step->index + 1, 'type' => $step->type->label()]),
            $status, $startedAt, $this->clock->now(), null, $output,
        );

        $this->mutate($request, static function (ConversationState $state) use ($event): void {
            $state->activity[] = $event;
        });
    }

    /** Final write: plan status, summary message, idle. Wakes the agent unless the user stopped the run. */
    public function finish(ExecutionRequest $request, User $user, ExecutionResult $result): void
    {
        $text = $this->summary($result);
        $message = new StoredMessage((string) Str::uuid(), MessageRole::Assistant, $text, $this->clock->now());

        $written = $this->mutate($request, static function (ConversationState $state) use ($request, $result, $message): void {
            foreach ($state->plans as $key => $plan) {
                if ($plan->id === $request->planId && $plan->executionId === $request->executionId) {
                    $state->plans[$key] = $plan->withStatus($result->status);
                }
            }
            $state->messages[] = $message;
            $state->runStatus = RunStatus::Idle;
            $state->cancelRequested = false;
        });

        if (! $written) {
            return;
        }

        Notification::make()->title($text)->sendToDatabase($user);

        if (! $result->wasCancelled()) {
            $this->resumes->resume($request->userId, $request->serverId, $request->conversationId, $request->runId);
        }
    }

    /** @param callable(ConversationState): void $change @return bool whether the conversation still matched */
    private function mutate(ExecutionRequest $request, callable $change): bool
    {
        $current = $this->store->get($request->userId, $request->serverId);
        if ($current === null || ! $request->matches($current)) {
            return false;
        }

        $matched = false;
        $this->store->update($request->userId, $request->serverId, function (ConversationState $state) use ($request, $change, &$matched): void {
            if ($request->matches($state)) {
                $matched = true;
                $change($state);
            }
        });

        return $matched;
    }

    private function summary(ExecutionResult $result): string
    {
        $counts = ['done' => $result->done, 'total' => $result->total];

        if ($result->wasCancelled()) {
            return __('minepilot::history.execution.summary_cancelled', $counts);
        }
        if ($result->unverified) {
            return __('minepilot::history.execution.summary_unverified', $counts + ['step' => ($result->failedStep ?? 0) + 1]);
        }
        if ($result->reason === null) {
            return __('minepilot::history.execution.summary', $counts);
        }

        if ($result->failedStep === null) {
            return $result->reason;
        }

        $text = __('minepilot::history.execution.summary_failed', $counts + ['step' => ($result->failedStep ?? 0) + 1, 'reason' => $result->reason]);

        return $result->rollback === null ? $text : $text.' '.__('minepilot::history.rollback.auto_summary', [
            'done' => $result->rollback->rolledBack,
            'skipped' => $result->rollback->skipped,
        ]);
    }
}
