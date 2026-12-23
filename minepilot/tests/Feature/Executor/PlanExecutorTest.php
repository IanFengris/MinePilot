<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Agents\StoreActivitySink;
use MinePilot\Backups\RollbackService;
use MinePilot\Conversation\ActivityEvent;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;
use MinePilot\Enums\AgentRole;
use MinePilot\Exceptions\ServerInConflict;
use MinePilot\Plans\Execution\StepPreflight;
use MinePilot\Plans\PlanExecutor;
use MinePilot\Plans\StepHandlerRegistry;
use MinePilot\Support\CacheKeys;
use MinePilot\Tools\ToolContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Cache\ArrayStore;
use Carbon\CarbonImmutable;
use MinePilot\Plans\Execution\ExecutionResult;
use MinePilot\Plans\Execution\ExecutionReporter;
use MinePilot\Jobs\Contracts\ResumesAgent;
use App\Enums\ServerState;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use MinePilot\Enums\ChangeStatus;
use MinePilot\Enums\PlanStatus;
use MinePilot\Enums\RunStatus;
use MinePilot\Enums\StepType;
use MinePilot\Models\ChangeRecord;
use MinePilot\Models\FileSnapshot;
use MinePilot\Models\ServerSettings;
use MinePilot\Plans\Execution\ExecutionRequest;
use MinePilot\Tests\Feature\Executor\ExecutorFixture as Fx;
use MinePilot\Tests\Feature\Plans\PlansFixture;

const EXECUTOR_OLD_MOTD = "motd=old\n";
const EXECUTOR_NEW_MOTD = "motd=new\n";

test('test_applies_a_file_write_with_snapshot_record_and_summary', function () {
    $fx = (new Fx())->approve([Fx::writeStep(0, 'server.properties', EXECUTOR_NEW_MOTD, EXECUTOR_OLD_MOTD)]);
    $fx->gateway->put('server.properties', EXECUTOR_OLD_MOTD);

    $fx->run();

    $record = ChangeRecord::query()->firstOrFail();
    $snapshot = FileSnapshot::query()->firstOrFail();
    expect($fx->gateway->files['server.properties'])->toBe(EXECUTOR_NEW_MOTD)
        ->and($record->status)->toBe(ChangeStatus::Applied)
        ->and($record->after_sha256)->toBe(hash('sha256', EXECUTOR_NEW_MOTD))
        ->and($record->execution_id)->toBe($fx->executionId)
        ->and($snapshot->sha256)->toBe(hash('sha256', EXECUTOR_OLD_MOTD))
        ->and(Storage::disk('local')->get($snapshot->disk_path))->not->toContain('motd')
        ->and(Crypt::decryptString(Storage::disk('local')->get($snapshot->disk_path)))->toBe(EXECUTOR_OLD_MOTD)
        ->and($snapshot->disk_path)->toContain('minepilot/snapshots/'.$fx->server->uuid.'/'.$record->uuid)
        ->and($fx->planStatus())->toBe(PlanStatus::Completed)
        ->and($fx->state()->runStatus)->toBe(RunStatus::Running) // the agent was woken
        ->and($fx->lastMessage())->toContain('1 of 1');
});

test('test_backup_fails_so_nothing_is_written', function () {
    $fx = new Fx();
    $fx->gateway->put('plugins/a.jar', 'jar');
    $fx->approve([$fx->previewed(StepType::FileDelete, ['paths' => ['plugins/a.jar']])]);
    $fx->gateway->failBackups = true;

    $fx->run();

    expect($fx->gateway->files)->toHaveKey('plugins/a.jar')
        ->and($fx->gateway->deleted)->toBe([])
        ->and($fx->gateway->writeLog)->not->toContain('deleteFiles:a.jar')
        ->and(ChangeRecord::query()->firstOrFail()->status)->toBe(ChangeStatus::Failed)
        ->and($fx->planStatus())->toBe(PlanStatus::Failed);
});

test('test_changed_file_stops_the_plan_before_any_write', function () {
    $fx = (new Fx())->approve([Fx::writeStep(0, 'server.properties', EXECUTOR_NEW_MOTD, EXECUTOR_OLD_MOTD)]);
    $fx->gateway->put('server.properties', "motd=edited by someone else\n");

    $fx->run();

    expect($fx->gateway->files['server.properties'])->toBe("motd=edited by someone else\n")
        ->and($fx->gateway->writeLog)->toBe([])
        ->and($fx->planStatus())->toBe(PlanStatus::Failed)
        ->and(ChangeRecord::query()->firstOrFail()->status)->toBe(ChangeStatus::Failed);
});

test('test_a_target_changed_after_approval_is_neither_deleted_nor_unpacked', function (StepType $type, array $params, string $path, bool $tooBigToRead) {
    config(['minepilot.max_file_read_bytes' => $tooBigToRead ? 1 : 512000]);
    $fx = new Fx();
    $fx->gateway->put('keep.txt', 'k')->put($path, 'approved');
    $fx->approve([$fx->previewed($type, $params)]);
    $fx->gateway->put($path, 'edited later');

    $fx->run();

    expect($fx->gateway->files)->toBe(['keep.txt' => 'k', $path => 'edited later'])
        ->and($fx->gateway->decompressed)->toBe([])
        ->and($fx->planStatus())->toBe(PlanStatus::Failed);
})->with([
    'second file of a delete' => [StepType::FileDelete, ['paths' => ['keep.txt', 'a.txt']], 'a.txt', false],
    'big file' => [StepType::FileDelete, ['paths' => ['a.txt']], 'a.txt', true],
    'plugin' => [StepType::ContentRemove, ['path' => 'plugins/A.jar'], 'plugins/A.jar', false],
    'archive' => [StepType::ArchiveExtract, ['path' => 'a.zip'], 'a.zip', false],
]);

test('test_a_folder_that_got_a_new_file_after_approval_is_not_deleted', function () {
    $fx = new Fx();
    $fx->gateway->put('old/a.txt', 'a');
    $fx->approve([$fx->previewed(StepType::FileDelete, ['paths' => ['old']])]);
    $fx->gateway->put('old/new.txt', 'n');

    $fx->run();

    expect($fx->gateway->files)->toHaveKeys(['old/a.txt', 'old/new.txt'])->and($fx->planStatus())->toBe(PlanStatus::Failed);
});

test('test_rerun_of_the_same_execution_does_not_write_twice', function () {
    $fx = (new Fx())->approve([Fx::writeStep(0, 'server.properties', EXECUTOR_NEW_MOTD, EXECUTOR_OLD_MOTD)]);
    $fx->gateway->put('server.properties', EXECUTOR_OLD_MOTD);
    $fx->run();

    // Simulate a redelivered job: the plan is approved again, but the step's record is already applied.
    $fx->store->update($fx->user->id, $fx->server->id, function ($s): void {
        $s->plans['plan-1'] = $s->plans['plan-1']->withStatus(PlanStatus::Approved);
    });
    $fx->run();

    expect(array_keys(array_filter($fx->gateway->writeLog, fn ($l) => str_starts_with($l, 'writeFile:'))))->toHaveCount(1)
        ->and(ChangeRecord::query()->count())->toBe(1)
        ->and($fx->planStatus())->toBe(PlanStatus::Completed);
});

test('test_mismatched_ids_abort_the_job_without_touching_anything', function (string $field) {
    $fx = (new Fx())->approve([Fx::writeStep(0, 'server.properties', EXECUTOR_NEW_MOTD, EXECUTOR_OLD_MOTD)]);
    $fx->gateway->put('server.properties', EXECUTOR_OLD_MOTD);
    $r = $fx->request;
    $args = [$r->userId, $r->serverId, $r->conversationId, $r->runId, $r->planId, $r->planHash, $r->executionId];
    $positions = ['conversationId' => 2, 'runId' => 3, 'planHash' => 5, 'executionId' => 6];
    $args[$positions[$field]] = 'something-else';

    $fx->run(new ExecutionRequest(...$args));

    expect($fx->gateway->writeLog)->toBe([])
        ->and(ChangeRecord::query()->count())->toBe(0)
        ->and($fx->planStatus())->toBe(PlanStatus::Approved)
        ->and($fx->state()->runStatus)->toBe(RunStatus::Executing)
        ->and($fx->state()->messages)->toBe([]);
})->with(['conversationId', 'runId', 'planHash', 'executionId']);

test('test_late_job_does_not_recreate_a_deleted_conversation', function () {
    $fx = (new Fx())->approve([Fx::writeStep(0, 'server.properties', EXECUTOR_NEW_MOTD, EXECUTOR_OLD_MOTD)]);
    $fx->gateway->put('server.properties', EXECUTOR_OLD_MOTD);
    $fx->store->delete($fx->user->id, $fx->server->id);

    $fx->run();

    expect($fx->store->get($fx->user->id, $fx->server->id))->toBeNull()
        ->and($fx->gateway->writeLog)->toBe([]);
});

test('test_same_plan_hash_on_two_servers_does_not_collide', function () {
    $hash = hash('sha256', 'shared');
    $a = (new Fx(null, $hash))->approve([Fx::writeStep(0, 'server.properties', EXECUTOR_NEW_MOTD, EXECUTOR_OLD_MOTD)]);
    $a->gateway->put('server.properties', EXECUTOR_OLD_MOTD);
    $a->run();

    $b = (new Fx(null, $hash))->approve([Fx::writeStep(0, 'server.properties', EXECUTOR_NEW_MOTD, EXECUTOR_OLD_MOTD)]);
    $b->gateway->put('server.properties', EXECUTOR_OLD_MOTD);
    $b->run();

    expect(ChangeRecord::query()->where('plan_hash', $hash)->count())->toBe(2)
        ->and($b->gateway->files['server.properties'])->toBe(EXECUTOR_NEW_MOTD)
        ->and($b->planStatus())->toBe(PlanStatus::Completed);
});

test('test_redacted_placeholder_is_never_written', function () {
    $fx = (new Fx())->approve([Fx::writeStep(0, 'server.properties', "rcon.password=«redacted:rcon.password»\n", EXECUTOR_OLD_MOTD)]);
    $fx->gateway->put('server.properties', EXECUTOR_OLD_MOTD);

    $fx->run();

    expect($fx->gateway->files['server.properties'])->toBe(EXECUTOR_OLD_MOTD)
        ->and($fx->planStatus())->toBe(PlanStatus::Failed);
});

test('test_revoked_permission_blocks_the_step', function () {
    $stranger = User::factory()->create(); // not owner, no subuser rights
    $fx = (new Fx($stranger))->approve([Fx::writeStep(0, 'server.properties', EXECUTOR_NEW_MOTD, EXECUTOR_OLD_MOTD)]);
    $fx->gateway->put('server.properties', EXECUTOR_OLD_MOTD);

    $fx->run();

    expect($fx->gateway->files['server.properties'])->toBe(EXECUTOR_OLD_MOTD)
        ->and($fx->planStatus())->toBe(PlanStatus::Failed)
        ->and($fx->lastMessage())->toContain(__('minepilot::history.errors.permission_removed'));
});

test('test_stop_requested_before_the_job_starts_cancels_the_plan', function () {
    $fx = (new Fx())->approve([Fx::writeStep(0, 'server.properties', EXECUTOR_NEW_MOTD, EXECUTOR_OLD_MOTD)]);
    $fx->gateway->put('server.properties', EXECUTOR_OLD_MOTD);
    $fx->store->update($fx->user->id, $fx->server->id, fn ($s) => $s->cancelRequested = true);

    $fx->run();

    expect($fx->gateway->writeLog)->toBe([])
        ->and($fx->planStatus())->toBe(PlanStatus::Cancelled)
        ->and($fx->state()->runStatus)->toBe(RunStatus::Idle)
        ->and($fx->state()->cancelRequested)->toBeFalse();
});

test('test_auto_rollback_undoes_earlier_steps_when_a_later_step_fails', function () {
    $fx = (new Fx())->approve([
        Fx::writeStep(0, 'a.txt', 'A2', 'A1'),
        Fx::writeStep(1, 'c.txt', 'C2', 'C1'),
        Fx::writeStep(2, 'b.txt', 'B2', 'B1'),
    ]);
    $fx->gateway->put('a.txt', 'A1')->put('c.txt', 'C1')->put('b.txt', 'changed meanwhile');
    ServerSettings::factory()->create(['server_id' => $fx->server->id, 'auto_rollback' => true]);

    $fx->run();

    expect($fx->gateway->files['a.txt'])->toBe('A1')
        ->and($fx->gateway->files['c.txt'])->toBe('C1')
        ->and($fx->gateway->files['b.txt'])->toBe('changed meanwhile')
        ->and(ChangeRecord::query()->where('step_index', 0)->where('execution_id', $fx->executionId)->first()->status)->toBe(ChangeStatus::RolledBack)
        ->and($fx->planStatus())->toBe(PlanStatus::Failed);
});

test('test_auto_rollback_counts_a_change_only_the_full_backup_can_undo', function () {
    $fx = (new Fx())->approve([Fx::writeStep(0, 'a.txt', 'A2', 'A1')]);
    ChangeRecord::factory()->create(['server_id' => $fx->server->id, 'execution_id' => $fx->executionId, 'step_type' => StepType::FileDelete, 'status' => ChangeStatus::Applied]);
    ChangeRecord::factory()->create(['server_id' => $fx->server->id, 'execution_id' => $fx->executionId, 'step_index' => 1, 'step_type' => StepType::Power, 'status' => ChangeStatus::Applied]);

    $summary = app(RollbackService::class)->rollbackExecution($fx->executionId, $fx->user);

    expect([$summary->rolledBack, $summary->skipped])->toBe([0, 1]);
});

test('test_a_server_suspended_after_the_job_started_stops_the_next_step', function () {
    $fx = (new Fx())->approve([$step = Fx::writeStep(0, 'a.txt', 'A2', 'A1')]);
    $fx->gateway->put('a.txt', 'A1');
    $loaded = Server::query()->findOrFail($fx->server->id);
    Server::query()->whereKey($loaded->id)->update(['status' => ServerState::Suspended]);
    $handler = app(StepHandlerRegistry::class)->get(StepType::FileWrite);

    expect(fn () => app(StepPreflight::class)->recheck($loaded, $step, $handler))->toThrow(ServerInConflict::class);
});

test('test_job_uses_one_try_and_carries_every_id', function () {
    $fx = (new Fx())->approve([Fx::writeStep(0, 'server.properties', EXECUTOR_NEW_MOTD, EXECUTOR_OLD_MOTD)]);
    $job = $fx->job();

    expect($job->tries)->toBe(1)
        ->and($job->executionId)->toBe($fx->executionId)
        ->and($job->runId)->toBe($fx->request->runId)
        ->and($job->conversationId)->toBe($fx->request->conversationId);
});

test('test_an_exclusion_added_after_approval_blocks_the_step', function () {
    $fx = (new Fx())->approve([Fx::writeStep(0, 'server.properties', EXECUTOR_NEW_MOTD, EXECUTOR_OLD_MOTD)]);
    $fx->gateway->put('server.properties', EXECUTOR_OLD_MOTD);
    $fx->store->update($fx->user->id, $fx->server->id, fn ($s) => $s->exclusions = ['server.properties']);

    $fx->run();

    expect($fx->gateway->writeLog)->toBe([])
        ->and($fx->planStatus())->toBe(PlanStatus::Failed);
});

test('test_removed_minepilot_access_stops_a_queued_plan', function () {
    $user = User::factory()->create();
    $fx = new Fx($user);
    Subuser::query()->create([
        'user_id' => $user->id,
        'server_id' => $fx->server->id,
        'permissions' => array_values(array_diff(PlansFixture::everything(), ['minepilot.use'])),
    ]);
    $fx->approve([Fx::writeStep(0, 'server.properties', EXECUTOR_NEW_MOTD, EXECUTOR_OLD_MOTD)]);
    $fx->gateway->put('server.properties', EXECUTOR_OLD_MOTD);

    $fx->run();

    expect($fx->gateway->writeLog)->toBe([])
        ->and($fx->planStatus())->toBe(PlanStatus::Failed)
        ->and($fx->lastMessage())->toContain(__('minepilot::history.errors.permission_removed'));
});

test('test_a_rename_never_overwrites_a_file_created_after_approval', function () {
    $f = new Fx();
    $f->gateway->put('a.yml', 'old');
    $f->approve([$f->previewed(StepType::FileRename, ['from' => 'a.yml', 'to' => 'b.yml'])]);
    $f->gateway->put('b.yml', 'newer');

    $f->run();

    expect($f->gateway->renames)->toBe([])->and($f->gateway->readFile($f->server, 'b.yml'))->toBe('newer')
        ->and($f->state()->plans['plan-1']->status)->toBe(PlanStatus::Failed);
});

test('test_stop_during_the_last_step_does_not_wake_the_agent', function (string $end) {
    $f = new Fx();
    $f->approve([Fx::writeStep(0, 'a.yml', 'x', null)]);
    $f->store->update($f->user->id, $f->server->id, static fn ($s) => $s->cancelRequested = true);

    $reporter = app(ExecutionReporter::class);
    $end === 'finish' ? $reporter->finish($f->request, $f->user, ExecutionResult::completed(1, 1)) : $reporter->abandon($f->request);

    expect(app(ResumesAgent::class)->calls)->toBe([])->and($f->state()->runStatus)->toBe(RunStatus::Idle);
})->with(['finish', 'abandon']);

test('test_a_snapshot_counts_with_the_bytes_it_takes_on_disk', function () {
    $f = new Fx();
    $old = str_repeat('a', 3000);
    $f->gateway->put('a.yml', $old);
    $f->approve([Fx::writeStep(0, 'a.yml', 'new', $old)])->run();

    $snapshot = FileSnapshot::query()->where('server_id', $f->server->id)->firstOrFail();

    expect($snapshot->size_bytes)->toBe(Storage::disk('local')->size($snapshot->disk_path))->toBeGreaterThan(3000);
});

/** A cache that refuses every write once $full is set. */
function fillingCache(): ArrayStore
{
    $store = new class () extends ArrayStore {
        public bool $full = false;

        public function put($key, $value, $seconds)
        {
            return $this->full ? false : parent::put($key, $value, $seconds);
        }
    };
    Cache::extend('filling', fn () => Cache::repository($store));
    config(['cache.stores.filling' => ['driver' => 'filling'], 'cache.default' => 'filling']);

    return $store;
}

test('test_a_refused_activity_write_does_not_break_off_the_plan', function () {
    $f = new Fx();
    $store = fillingCache();
    $f->approve([Fx::writeStep(0, 'a.yml', 'x', null)]);
    $store->full = true;

    app(ExecutionReporter::class)->step($f->request, Fx::writeStep(0, 'a.yml', 'x', null), ActivityStatus::Completed, CarbonImmutable::now());

    expect($f->state()->activity)->toBe([]);
});

test('test_a_refused_activity_write_does_not_discard_a_tool_result', function () {
    $f = new Fx();
    $store = fillingCache();
    $f->approve([Fx::writeStep(0, 'a.yml', 'x', null)]);
    $store->full = true;
    $event = new ActivityEvent('e', 'main', null, ActivityType::ToolCall, 't', ActivityStatus::Completed, CarbonImmutable::now());

    app(StoreActivitySink::class)->record(new ToolContext($f->user, $f->server, $f->state(), 'main', AgentRole::Main), $event);

    expect($f->state()->activity)->toBe([]);
});

test('test_a_dead_job_frees_its_write_lock_but_never_another_one', function () {
    $f = (new Fx())->approve([Fx::writeStep(0, 'a.yml', 'x', null)]);
    $key = CacheKeys::serverWriteLock($f->server->id);

    Cache::lock($key, 600, $f->executionId)->get();
    app(PlanExecutor::class)->abandon($f->request);
    expect(Cache::lock($key, 600, 'other')->get())->toBeTrue();

    app(PlanExecutor::class)->abandon($f->request);
    expect(Cache::lock($key, 600)->get())->toBeFalse();
});

test('test_the_user_hears_about_a_plan_whose_chat_was_deleted_meanwhile', function () {
    $f = (new Fx())->approve([Fx::writeStep(0, 'a.yml', 'x', null)]);
    $f->store->delete($f->user->id, $f->server->id);

    app(ExecutionReporter::class)->finish($f->request, $f->user, ExecutionResult::cancelled(1, 3));

    expect($f->user->notifications()->count())->toBe(1);
});

test('test_auto_rollback_does_not_bring_back_a_file_deleted_while_the_backup_ran', function () {
    $fx = new Fx();
    $fx->gateway->put('a.txt', 'A')->put('b.txt', 'B');
    $fx->approve([$fx->previewed(StepType::FileDelete, ['paths' => ['a.txt', 'b.txt']])]);
    ServerSettings::factory()->create(['server_id' => $fx->server->id, 'auto_rollback' => true]);
    // The recheck happens after the snapshots, so the file has to vanish between the two.
    FileSnapshot::created(function (FileSnapshot $snapshot) use ($fx): void {
        if ($snapshot->path === 'b.txt') {
            unset($fx->gateway->files['a.txt']);
        }
    });

    $fx->run();

    expect($fx->planStatus())->toBe(PlanStatus::Failed)
        ->and($fx->gateway->files)->toBe(['b.txt' => 'B']);
});
