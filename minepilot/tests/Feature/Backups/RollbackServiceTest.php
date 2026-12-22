<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use App\Models\User;
use MinePilot\Backups\RollbackService;
use MinePilot\Enums\ChangeStatus;
use MinePilot\Enums\RiskLevel;
use MinePilot\Enums\StepType;
use MinePilot\Exceptions\AccessDenied;
use MinePilot\Exceptions\RollbackConflict;
use MinePilot\Models\ChangeRecord;
use MinePilot\Plans\PlanStep;
use MinePilot\Tests\Feature\Executor\ExecutorFixture as Fx;

/** Applies one write through the real executor and returns the fixture and its change record. */
function appliedWrite(): array
{
    $fx = (new Fx())->approve([Fx::writeStep(0, 'server.properties', "new\n", "old\n")]);
    $fx->gateway->put('server.properties', "old\n");
    $fx->run();

    return [$fx, ChangeRecord::query()->where('execution_id', $fx->executionId)->firstOrFail()];
}

test('test_rollback_restores_the_snapshot_and_is_its_own_change_record', function () {
    [$fx, $change] = appliedWrite();

    $rollback = app(RollbackService::class)->rollbackChange($change, $fx->user);

    expect($fx->gateway->files['server.properties'])->toBe("old\n")
        ->and($change->fresh()->status)->toBe(ChangeStatus::RolledBack)
        ->and($rollback->status)->toBe(ChangeStatus::Applied)
        ->and($rollback->id)->not->toBe($change->id)
        ->and($rollback->snapshots()->count())->toBe(1); // the state it replaced, so it can be undone too
});

test('test_rollback_with_a_conflict_needs_force', function () {
    [$fx, $change] = appliedWrite();
    $fx->gateway->put('server.properties', "edited later\n");

    expect(fn () => app(RollbackService::class)->rollbackChange($change, $fx->user))
        ->toThrow(RollbackConflict::class);
    expect($fx->gateway->files['server.properties'])->toBe("edited later\n")
        ->and($change->fresh()->status)->toBe(ChangeStatus::Applied);

    app(RollbackService::class)->rollbackChange($change, $fx->user, true);

    expect($fx->gateway->files['server.properties'])->toBe("old\n");
});

test('test_rollback_of_a_created_file_deletes_it', function () {
    $fx = (new Fx())->approve([new PlanStep(0, StepType::FileCreate, ['path' => 'new.txt', 'content' => 'x'], 'r', RiskLevel::Low)]);
    $fx->run();
    $change = ChangeRecord::query()->firstOrFail();
    expect($fx->gateway->files)->toHaveKey('new.txt');

    app(RollbackService::class)->rollbackChange($change, $fx->user);

    expect($fx->gateway->files)->not->toHaveKey('new.txt');
});

test('test_rollback_needs_file_write_permission', function () {
    [$fx, $change] = appliedWrite();

    expect(fn () => app(RollbackService::class)->rollbackChange($change, User::factory()->create()))
        ->toThrow(AccessDenied::class);
    expect($fx->gateway->files['server.properties'])->toBe("new\n");
});

test('test_rolled_back_change_cannot_be_rolled_back_twice', function () {
    [$fx, $change] = appliedWrite();
    app(RollbackService::class)->rollbackChange($change, $fx->user);

    expect(fn () => app(RollbackService::class)->rollbackChange($change, $fx->user))
        ->toThrow(MinePilot\Exceptions\RollbackFailed::class);
});
