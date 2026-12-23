<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use App\Enums\ServerState;
use App\Models\Subuser;
use App\Models\User;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use MinePilot\Backups\ChangeDiff;
use MinePilot\Backups\RollbackService;
use MinePilot\Enums\ChangeStatus;
use MinePilot\Enums\RiskLevel;
use MinePilot\Enums\StepType;
use MinePilot\Exceptions\AccessDenied;
use MinePilot\Exceptions\RollbackConflict;
use MinePilot\Exceptions\RollbackFailed;
use MinePilot\Exceptions\ServerInConflict;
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

/** Renames a.txt to b.txt through the real executor. */
function appliedRename(): array
{
    $fx = (new Fx())->approve([new PlanStep(0, StepType::FileRename, ['from' => 'a.txt', 'to' => 'b.txt'], 'r', RiskLevel::Low, null, hash('sha256', 'A'))]);
    $fx->gateway->put('a.txt', 'A');
    $fx->run();

    return [$fx, ChangeRecord::query()->firstOrFail()];
}

test('test_rollback_of_a_rename_restores_the_old_name', function () {
    [$fx, $change] = appliedRename();

    app(RollbackService::class)->rollbackChange($change, $fx->user);

    expect($fx->gateway->files)->toBe(['a.txt' => 'A']);
});

test('test_rollback_of_a_rename_needs_force_after_newer_edits', function (string $path) {
    [$fx, $change] = appliedRename();
    $fx->gateway->put($path, 'newer');

    expect(fn () => app(RollbackService::class)->rollbackChange($change, $fx->user))->toThrow(RollbackConflict::class);
    expect($fx->gateway->files[$path])->toBe('newer');

    app(RollbackService::class)->rollbackChange($change, $fx->user, true);

    expect($fx->gateway->files)->toBe(['a.txt' => 'A']);
})->with(['a.txt', 'b.txt']);

test('test_rollback_of_a_rename_needs_force_when_the_file_was_deleted_since', function () {
    [$fx, $change] = appliedRename();
    unset($fx->gateway->files['b.txt']);

    expect(fn () => app(RollbackService::class)->rollbackChange($change, $fx->user))->toThrow(RollbackConflict::class);
    expect($fx->gateway->files)->toBe([]);

    app(RollbackService::class)->rollbackChange($change, $fx->user, true);

    expect($fx->gateway->files)->toBe(['a.txt' => 'A']);
});

test('test_a_partially_pruned_rename_is_refused', function () {
    [$fx, $change] = appliedRename();
    $change->snapshots()->where('existed', true)->delete();

    expect(fn () => app(RollbackService::class)->rollbackChange($change, $fx->user, true))->toThrow(RollbackFailed::class);
    expect($fx->gateway->files)->toBe(['b.txt' => 'A']);
});

test('test_rollback_needs_the_delete_and_create_permissions_it_uses', function (array $permissions, string $missing) {
    [$fx, $change] = appliedRename();
    $user = User::factory()->create();
    Subuser::query()->create([
        'user_id' => $user->id, 'server_id' => $fx->server->id,
        'permissions' => ['minepilot.file_write', 'file.update', ...$permissions],
    ]);

    expect(fn () => app(RollbackService::class)->rollbackChange($change, $user))->toThrow(AccessDenied::class, $missing);
    expect($fx->gateway->files)->toBe(['b.txt' => 'A']);
})->with([
    'no delete' => [['minepilot.file_create', 'file.create'], 'minepilot.file_delete'],
    'no create' => [['minepilot.file_delete', 'file.delete'], 'minepilot.file_create'],
]);

test('test_rollback_is_refused_while_the_server_is_in_a_conflict_state', function () {
    [$fx, $change] = appliedWrite();
    $fx->server->forceFill(['status' => ServerState::Suspended])->save();

    expect(fn () => app(RollbackService::class)->rollbackChange($change, $fx->user, true))->toThrow(ServerInConflict::class);
    expect($fx->gateway->files['server.properties'])->toBe("new\n");
});

test('test_undoing_a_rename_rollback_needs_no_force', function () {
    [$fx, $change] = appliedRename();
    $rollback = app(RollbackService::class)->rollbackChange($change, $fx->user);

    app(RollbackService::class)->rollbackChange($rollback, $fx->user);

    expect($fx->gateway->files)->toBe(['b.txt' => 'A']);
});

test('test_an_unverified_write_needs_force_only_when_the_content_differs', function () {
    [$fx, $change] = appliedWrite();
    $change->update(['status' => ChangeStatus::Failed, 'after_sha256' => null]);

    expect(fn () => app(RollbackService::class)->rollbackChange($change, $fx->user))->toThrow(RollbackConflict::class);

    $fx->gateway->put('server.properties', "old\n");
    app(RollbackService::class)->rollbackChange($change, $fx->user);

    expect($change->fresh()->status)->toBe(ChangeStatus::RolledBack);
});

/** Deletes a.txt and b.txt in one step through the real executor. */
function appliedDelete(): array
{
    $fx = new Fx();
    $fx->gateway->put('a.txt', 'A')->put('b.txt', 'B');
    $fx->approve([$fx->previewed(StepType::FileDelete, ['paths' => ['a.txt', 'b.txt']])]);
    $fx->run();

    return [$fx, ChangeRecord::query()->firstOrFail()];
}

test('test_rollback_of_a_delete_needs_force_when_the_file_was_recreated', function () {
    [$fx, $change] = appliedDelete();
    $fx->gateway->put('a.txt', 'newer');

    expect(fn () => app(RollbackService::class)->rollbackChange($change, $fx->user))->toThrow(RollbackConflict::class);
    expect($fx->gateway->files)->toBe(['a.txt' => 'newer']);

    app(RollbackService::class)->rollbackChange($change, $fx->user, true);

    expect($fx->gateway->files)->toBe(['a.txt' => 'A', 'b.txt' => 'B']);
});

test('test_a_partially_pruned_multi_file_delete_is_refused', function () {
    [$fx, $change] = appliedDelete();
    $change->snapshots()->where('path', 'a.txt')->delete();

    expect(fn () => app(RollbackService::class)->rollbackChange($change, $fx->user, true))->toThrow(RollbackFailed::class);
    expect($fx->gateway->files)->toBe([]);
});

test('test_undoing_a_multi_file_rollback_needs_force_only_after_newer_edits', function () {
    [$fx, $change] = appliedDelete();
    $rollback = app(RollbackService::class)->rollbackChange($change, $fx->user);
    $fx->gateway->put('a.txt', 'newer');

    expect(fn () => app(RollbackService::class)->rollbackChange($rollback, $fx->user))->toThrow(RollbackConflict::class);
    expect($fx->gateway->files)->toBe(['a.txt' => 'newer', 'b.txt' => 'B']);

    $fx->gateway->put('a.txt', 'A');
    $again = app(RollbackService::class)->rollbackChange($rollback, $fx->user);
    expect($fx->gateway->files)->toBe([]);

    app(RollbackService::class)->rollbackChange($again, $fx->user);
    expect($fx->gateway->files)->toBe(['a.txt' => 'A', 'b.txt' => 'B']);
});

test('test_a_damaged_snapshot_is_refused_before_anything_is_written', function () {
    [$fx, $change] = appliedWrite();
    Storage::disk('local')->put($change->snapshots()->firstOrFail()->disk_path, 'garbage');

    expect(fn () => app(RollbackService::class)->rollbackChange($change, $fx->user, true))->toThrow(RollbackFailed::class);
    expect($fx->gateway->files['server.properties'])->toBe("new\n");
});

test('test_a_snapshot_stored_before_encryption_can_still_be_restored', function () {
    [$fx, $change] = appliedWrite();
    Storage::disk('local')->put($change->snapshots()->firstOrFail()->disk_path, "old\n");

    app(RollbackService::class)->rollbackChange($change, $fx->user);

    expect($fx->gateway->files['server.properties'])->toBe("old\n");
});

test('test_with_a_replaced_app_key_nothing_is_overwritten_and_no_diff_is_shown', function () {
    [$fx, $change] = appliedWrite();
    Crypt::swap(new Encrypter(str_repeat('k', 32), 'AES-256-CBC'));

    expect(fn () => app(RollbackService::class)->rollbackChange($change, $fx->user, true))->toThrow(RollbackFailed::class)
        ->and($fx->gateway->files['server.properties'])->toBe("new\n")
        ->and(app(ChangeDiff::class)->build($change)->diff)->toBeNull();
});

test('test_a_rollback_that_cannot_delete_the_file_is_not_a_success', function () {
    $fx = (new Fx())->approve([new PlanStep(0, StepType::FileCreate, ['path' => 'new.txt', 'content' => 'x'], 'r', RiskLevel::Low)]);
    $fx->run();
    $change = ChangeRecord::query()->firstOrFail();
    $fx->gateway->ignoreDeletes = true;

    expect(fn () => app(RollbackService::class)->rollbackChange($change, $fx->user))->toThrow(RollbackFailed::class)
        ->and($change->fresh()->status)->toBe(ChangeStatus::Applied);
});

test('test_an_unfinished_write_does_not_bring_back_a_file_someone_deleted', function () {
    [$fx, $change] = appliedWrite();
    $change->update(['status' => ChangeStatus::Failed, 'after_sha256' => null]);
    $fx->gateway->files = [];

    expect(fn () => app(RollbackService::class)->rollbackChange($change, $fx->user))->toThrow(RollbackConflict::class)
        ->and($fx->gateway->files)->toBe([]);
});
