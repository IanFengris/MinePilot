<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans\Execution;

use App\Models\Server;
use App\Models\User;
use MinePilot\Access\PathGuard;
use MinePilot\Backups\BackupPolicy;
use MinePilot\Backups\BackupService;
use MinePilot\Backups\ChangeRecorder;
use MinePilot\Enums\ChangeStatus;
use MinePilot\Exceptions\StepFailed;
use MinePilot\Models\ChangeRecord;
use MinePilot\Plans\Contracts\ReportsTargetPath;
use MinePilot\Plans\Contracts\StepHandler;
use MinePilot\Plans\Contracts\StepOutcome;
use MinePilot\Plans\PlanStep;
use MinePilot\Plans\StepHandlerRegistry;
use Throwable;

/**
 * Runs ONE plan step in the order of plan 8.5 step 3: idempotency, preflight, backup, execute, verify,
 * ChangeRecord. A ChangeRecord is opened before anything is written and closed afterwards.
 * Throws on failure; the PlanExecutor decides what that means for the plan.
 */
final class StepRunner
{
    public function __construct(
        private readonly StepHandlerRegistry $handlers,
        private readonly StepPreflight $preflight,
        private readonly BackupPolicy $policy,
        private readonly BackupService $backups,
        private readonly ChangeRecorder $records,
        private readonly PathGuard $guard,
    ) {
    }

    /** @throws Throwable */
    public function run(ExecutionRequest $request, PlanStep $step, User $user, Server $server): StepResult
    {
        $existing = $this->records->find($request->executionId, $step->index);
        if ($existing !== null) {
            return $this->afterExistingRecord($existing);
        }

        $handler = $this->handlers->get($step->type);
        $paths = $handler->paths($step);
        $record = $this->records->open(
            $server,
            $user,
            $request->planHash,
            $step->index,
            $step->type,
            // SECURITY/consistency: the normalised path, the same spelling FileSnapshot.path uses (S11).
            $paths === [] ? null : $this->guard->assertAllowed($paths[array_key_last($paths)]),
            $step->preview->summary ?? $step->reason,
            $request->executionId,
            $request->conversationId,
        );

        try {
            return $this->perform($request, $step, $user, $server, $handler, $record);
        } catch (Throwable $e) {
            $this->records->fail($record, $e);
            throw $e;
        }
    }

    /** Applied = idempotent skip. Anything else means an earlier attempt may have written: never repeat it. */
    private function afterExistingRecord(ChangeRecord $existing): StepResult
    {
        if ($existing->status === ChangeStatus::Applied) {
            return StepResult::Skipped;
        }

        throw new StepFailed(__('minepilot::history.errors.step_already_attempted'));
    }

    private function perform(
        ExecutionRequest $request,
        PlanStep $step,
        User $user,
        Server $server,
        StepHandler $handler,
        ChangeRecord $record,
    ): StepResult {
        $this->preflight->check($user, $server, $step, $handler);

        // SECURITY: nothing is written before this returns; a failed backup aborts the step.
        $backupUuid = $this->backups->protect($server, $record, $this->policy->planFor($step, $handler, $request->executionId));

        // The backup can take minutes: compare the approved base hash again so an edit made meanwhile is not overwritten (S2).
        $this->preflight->recheck($server, $step, $handler);

        $this->records->started($record);
        $outcome = $handler->execute($step, $server, $user);
        if (! $outcome->success) {
            throw new StepFailed($outcome->message);
        }

        if ($handler instanceof ReportsTargetPath) {
            $this->records->setTarget($record, $handler->targetPath($step, $outcome));
        }

        $verified = $this->verified($handler, $step, $server, $outcome);
        $this->records->complete(
            $record,
            $verified ? ChangeStatus::Applied : ChangeStatus::VerificationPending,
            $outcome->afterSha256,
            $outcome->backupUuid ?? $backupUuid,
        );

        return $verified ? StepResult::Applied : StepResult::Unverified;
    }

    /** A verification that throws counts as "unclear", not as a failed write. */
    private function verified(StepHandler $handler, PlanStep $step, Server $server, StepOutcome $outcome): bool
    {
        try {
            return $handler->verify($step, $server, $outcome);
        } catch (Throwable) {
            return false;
        }
    }
}
