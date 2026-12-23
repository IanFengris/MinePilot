<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use App\Models\Server;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Cache;
use MinePilot\Access\AccessGuard;
use MinePilot\Backups\RetentionService;
use MinePilot\Backups\RollbackService;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Exceptions\AccessDenied;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Plans\Execution\ExecutionClaim;
use MinePilot\Plans\Execution\ExecutionReporter;
use MinePilot\Plans\Execution\ExecutionRequest;
use MinePilot\Plans\Execution\ExecutionResult;
use MinePilot\Plans\Execution\StepResult;
use MinePilot\Plans\Execution\StepRunner;
use MinePilot\Support\CacheKeys;
use MinePilot\Support\Clock;
use Throwable;

/**
 * The only class that applies an approved plan (plan 8.5). It serialises writers per server, binds the run
 * to the stored conversation, runs the steps in order and reports. Everything that can change a server
 * goes through StepRunner, so every change has a backup and a ChangeRecord.
 */
final class PlanExecutor
{
    public function __construct(
        private readonly ExecutionClaim $claim,
        private readonly StepRunner $runner,
        private readonly ExecutionReporter $reporter,
        private readonly RollbackService $rollback,
        private readonly RetentionService $settings,
        private readonly Clock $clock,
        private readonly LogManager $log,
        private readonly AccessGuard $access,
        private readonly PlanStepChecker $checker,
        private readonly ConversationStore $store,
    ) {
    }

    /** Runs one approved plan. Returns without any effect when the request no longer matches the conversation. */
    public function execute(ExecutionRequest $request): void
    {
        $server = Server::query()->find($request->serverId);
        $user = User::query()->find($request->userId);
        if ($server === null || $user === null) {
            // The plan can never run: close it instead of leaving it "executing" (S3).
            $this->abandon($request);

            return;
        }

        $lock = Cache::lock(CacheKeys::serverWriteLock($request->serverId), (int) config('minepilot.executor_lock_seconds'), $request->executionId);

        try {
            $lock->block(
                (int) config('minepilot.executor_lock_wait_seconds'),
                fn () => $this->locked($request, $user, $server),
            );
        } catch (LockTimeoutException) {
            $this->abortBusy($request, $user);
        }
    }

    private function locked(ExecutionRequest $request, User $user, Server $server): void
    {
        try {
            $this->claimAndRun($request, $user, $server);
        } catch (Throwable $e) {
            $this->log->channel((string) config('minepilot.log_channel'))->error('minepilot.executor.crashed', [
                'execution_id' => $request->executionId, 'exception' => $e::class,
            ]);
            $this->abandon($request);
        }
    }

    /**
     * Recovery entry point (also used by ExecutePlanJob::failed): fails the still running plan of this
     * request and frees the conversation. Never throws.
     */
    public function abandon(ExecutionRequest $request): void
    {
        try {
            // A killed job never releases its lock, and nobody could roll back until it expires. Only the owner's lock is freed.
            Cache::restoreLock(CacheKeys::serverWriteLock($request->serverId), $request->executionId)->release();
            $this->reporter->abandon($request);
        } catch (Throwable $e) {
            $this->log->channel((string) config('minepilot.log_channel'))->error('minepilot.executor.abandon_failed', [
                'execution_id' => $request->executionId, 'exception' => $e::class,
            ]);
        }
    }

    private function claimAndRun(ExecutionRequest $request, User $user, Server $server): void
    {
        $plan = $this->claim->claim($request);
        if ($plan === null) {
            $this->log->channel((string) config('minepilot.log_channel'))
                ->info('minepilot.executor.aborted', ['execution_id' => $request->executionId]);

            return;
        }

        $this->reporter->finish($request, $user, $this->runSteps($plan, $request, $user, $server));
    }

    private function runSteps(Plan $plan, ExecutionRequest $request, User $user, Server $server): ExecutionResult
    {
        $done = 0;
        $total = count($plan->steps);

        // SECURITY: the user may have lost access to MinePilot while the plan was queued.
        try {
            $this->access->assertCanUse($user, $server);
        } catch (MinePilotException $e) {
            return ExecutionResult::failed(0, $total, null, $this->reason($e));
        }

        foreach ($plan->steps as $step) {
            if (! $this->claim->isActive($request)) {
                return ExecutionResult::cancelled($done, $total);
            }

            $started = $this->clock->now();
            try {
                // Exclusions are read fresh: the user may have added one after approving.
                $exclusions = $this->store->get($user->id, $server->id)->exclusions ?? [];
                $this->checker->assertNotExcluded([$step], $exclusions, $server);
                $result = $this->runner->run($request, $step, $user, $server);
            } catch (Throwable $e) {
                $this->reporter->step($request, $step, ActivityStatus::Failed, $started);

                return $this->failure($request, $user, $done, $total, $step->index, $e);
            }

            $this->reporter->step($request, $step, $result === StepResult::Unverified ? ActivityStatus::Failed : ActivityStatus::Completed, $started);
            if ($result === StepResult::Unverified) {
                return ExecutionResult::unverified($done, $total, $step->index);
            }
            $done++;
        }

        return ExecutionResult::completed($done, $total);
    }

    private function failure(ExecutionRequest $request, User $user, int $done, int $total, int $step, Throwable $error): ExecutionResult
    {
        $this->log->channel((string) config('minepilot.log_channel'))->warning('minepilot.executor.step_failed', [
            'execution_id' => $request->executionId, 'step' => $step, 'exception' => $error::class,
        ]);

        $summary = $this->settings->settingsFor($request->serverId)->auto_rollback
            ? $this->rollback->rollbackExecution($request->executionId, $user)
            : null;

        return ExecutionResult::failed($done, $total, $step, $this->reason($error), $summary);
    }

    private function reason(Throwable $error): string
    {
        return match (true) {
            $error instanceof AccessDenied => __('minepilot::history.errors.permission_removed'),
            $error instanceof MinePilotException => $error->userMessage(),
            default => __('minepilot::history.errors.unexpected'),
        };
    }

    /** Another writer held the server for too long: the plan did not start, so it fails without changes. */
    private function abortBusy(ExecutionRequest $request, User $user): void
    {
        if ($this->claim->claim($request) !== null) {
            $this->reporter->finish($request, $user, ExecutionResult::failed(0, 0, null, __('minepilot::history.errors.server_busy')));
        }
    }
}
