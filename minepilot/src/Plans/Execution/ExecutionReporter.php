<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\Execution;

use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use MinePilot\Conversation\ActivityEvent;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\PlanStatus;
use MinePilot\Enums\RunStatus;
use MinePilot\Exceptions\StorageFailed;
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
            (string) Str::uuid(),
            'main',
            null,
            ActivityType::PlanStep,
            __('minepilot::history.execution.activity_step', ['index' => $step->index + 1, 'type' => $step->type->label()]),
            $status,
            $startedAt,
            $this->clock->now(),
            null,
            $output,
        );

        // Only the activity line: losing it must not stop a plan halfway or skip its automatic rollback.
        try {
            $this->mutate($request, static function (ConversationState $state) use ($event): void {
                $state->activity[] = $event;
            });
        } catch (StorageFailed|LockTimeoutException) {
            Log::channel((string) config('minepilot.log_channel'))->warning('minepilot.executor.step_not_recorded', [
                'execution_id' => $request->executionId, 'step' => $step->index,
            ]);
        }
    }

    /** Final write: plan status, summary message, run status. Wakes the agent unless the user stopped the run. */
    public function finish(ExecutionRequest $request, User $user, ExecutionResult $result): void
    {
        $text = $this->summary($result);
        $message = new StoredMessage((string) Str::uuid(), MessageRole::Assistant, $text, $this->clock->now());

        // Stop can land during the last step, after the executor's last look: it must still keep the agent asleep.
        $stopped = false;
        $written = $this->mutate($request, static function (ConversationState $state) use ($request, $result, $message, &$stopped): void {
            $stopped = $state->cancelRequested;
            foreach ($state->plans as $key => $plan) {
                if ($plan->id === $request->planId && $plan->executionId === $request->executionId) {
                    $state->plans[$key] = $plan->withStatus($result->status);
                }
            }
            $state->messages[] = $message;
            // Never idle in between when the agent goes on: the page would stop refreshing.
            $state->runStatus = $stopped || $result->wasCancelled() ? RunStatus::Idle : RunStatus::Running;
            $state->cancelRequested = false;
        });

        if ($written && ! $stopped && ! $result->wasCancelled()) {
            $this->resumes->resume($request->userId, $request->serverId, $request->conversationId, $request->runId);
        }

        // Also when the chat is gone (logout, new conversation): the plan may have left the server half changed.
        Notification::make()->title($text)->sendToDatabase($user);
    }

    /**
     * Recovery after a crash, timeout or unexpected error: marks the still approved/executing plan of this run
     * as failed, clears runStatus and records an event. Does nothing when the plan already finished or the
     * conversation is gone or newer. Only ids and fixed texts are written, never exception messages.
     */
    public function abandon(ExecutionRequest $request): void
    {
        $now = $this->clock->now();
        $reason = __('minepilot::history.errors.unexpected');
        $event = new ActivityEvent(
            (string) Str::uuid(),
            'main',
            null,
            ActivityType::PlanStep,
            __('minepilot::history.execution.activity_abandoned'),
            ActivityStatus::Failed,
            $now,
            $now,
            null,
            $reason,
        );
        $message = new StoredMessage((string) Str::uuid(), MessageRole::Assistant, $reason, $now);

        $stopped = false;
        $written = $this->mutate($request, static function (ConversationState $state) use ($request, $event, $message, &$stopped): void {
            $stopped = $state->cancelRequested;
            $changed = false;
            foreach ($state->plans as $key => $plan) {
                if ($plan->id === $request->planId && $plan->executionId === $request->executionId
                    && in_array($plan->status, [PlanStatus::Approved, PlanStatus::Executing], true)) {
                    $state->plans[$key] = $plan->withStatus(PlanStatus::Failed);
                    $changed = true;
                }
            }
            if (! $changed) {
                throw new StaleRun(); // already finished: nothing to recover
            }
            $state->activity[] = $event;
            $state->messages[] = $message;
            $state->runStatus = $stopped ? RunStatus::Idle : RunStatus::Running;
            $state->cancelRequested = false;
        });

        if ($written && ! $stopped) {
            $this->resumes->resume($request->userId, $request->serverId, $request->conversationId, $request->runId);
        }
    }

    /** @param callable(ConversationState): void $change @return bool whether the conversation still matched */
    private function mutate(ExecutionRequest $request, callable $change): bool
    {
        try {
            $saved = $this->store->updateIfExists($request->userId, $request->serverId, function (ConversationState $state) use ($request, $change): void {
                if (! $request->matches($state)) {
                    throw new StaleRun(); // aborts before saving: a late job never writes into a newer conversation
                }
                $change($state);
            });
        } catch (StaleRun) {
            return false;
        }

        return $saved !== null;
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
