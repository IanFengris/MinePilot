<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use MinePilot\Backups\RetentionService;
use MinePilot\Models\ChangeRecord;
use MinePilot\Models\FileSnapshot;
use MinePilot\Models\ServerSettings;

function snapshotRow(ChangeRecord $change, int $bytes, string $createdAt): FileSnapshot
{
    $path = 'minepilot/snapshots/x/'.uniqid().'.bin';
    Storage::disk('local')->put($path, str_repeat('a', $bytes));

    return FileSnapshot::factory()->create([
        'change_record_id' => $change->id, 'server_id' => $change->server_id,
        'disk_path' => $path, 'size_bytes' => $bytes, 'created_at' => $createdAt,
    ]);
}

test('test_prunes_snapshots_older_than_the_retention_days', function () {
    Storage::fake('local');
    $change = ChangeRecord::factory()->create();
    ServerSettings::factory()->create(['server_id' => $change->server_id, 'snapshot_retention_days' => 7]);
    $old = snapshotRow($change, 10, now()->subDays(8)->toDateTimeString());
    $fresh = snapshotRow(ChangeRecord::factory()->create(['server_id' => $change->server_id]), 10, now()->subDay()->toDateTimeString());

    $deleted = app(RetentionService::class)->pruneAll();

    expect($deleted)->toBe(1)
        ->and(FileSnapshot::query()->find($old->id))->toBeNull()
        ->and(Storage::disk('local')->exists($old->disk_path))->toBeFalse()
        ->and(FileSnapshot::query()->find($fresh->id))->not->toBeNull();
});

test('test_prunes_oldest_snapshots_first_above_the_size_cap', function () {
    Storage::fake('local');
    $change = ChangeRecord::factory()->create();
    ServerSettings::factory()->create(['server_id' => $change->server_id, 'snapshot_max_mb' => 1]);
    $mb = 1048576;
    $first = snapshotRow($change, $mb, now()->subHours(3)->toDateTimeString());
    $second = snapshotRow(ChangeRecord::factory()->create(['server_id' => $change->server_id]), $mb, now()->subHours(2)->toDateTimeString());

    app(RetentionService::class)->pruneServer($change->server_id);

    expect(FileSnapshot::query()->find($first->id))->toBeNull()
        ->and(FileSnapshot::query()->find($second->id))->not->toBeNull();
});

test('test_pruning_removes_all_snapshots_of_a_change_together_and_keeps_all_zero_size_changes', function () {
    Storage::fake('local');
    $change = ChangeRecord::factory()->create();
    ServerSettings::factory()->create(['server_id' => $change->server_id, 'snapshot_max_mb' => 0]);
    $old = snapshotRow($change, 10, now()->toDateTimeString());
    $missing = FileSnapshot::factory()->create([
        'change_record_id' => $change->id, 'server_id' => $change->server_id,
        'disk_path' => '', 'size_bytes' => 0, 'existed' => false,
    ]);
    $created = FileSnapshot::factory()->create([
        'change_record_id' => ChangeRecord::factory()->create(['server_id' => $change->server_id])->id,
        'server_id' => $change->server_id, 'disk_path' => '', 'size_bytes' => 0, 'existed' => false,
    ]);

    expect(app(RetentionService::class)->pruneServer($change->server_id))->toBe(2)
        ->and(FileSnapshot::query()->whereKey([$old->id, $missing->id])->count())->toBe(0)
        ->and(FileSnapshot::query()->find($created->id))->not->toBeNull();
});

test('test_prune_sweeps_old_snapshot_files_that_have_no_row', function () {
    Storage::fake('local');
    $disk = Storage::disk('local');
    $change = ChangeRecord::factory()->create();
    $kept = snapshotRow($change, 1, now()->toDateTimeString())->disk_path;
    [$orphan, $fresh, $outside] = ['minepilot/snapshots/x/orphan.bin', 'minepilot/snapshots/x/fresh.bin', 'minepilot/other/x.bin'];
    foreach ([$orphan, $fresh, $outside] as $path) {
        $disk->put($path, 'a');
    }
    foreach ([$kept, $orphan, $outside] as $path) {
        touch($disk->path($path), now()->subDays(2)->getTimestamp());
    }

    app(RetentionService::class)->pruneAll();

    expect($disk->exists($orphan))->toBeFalse()
        ->and($disk->exists($kept))->toBeTrue()
        ->and($disk->exists($fresh))->toBeTrue()
        ->and($disk->exists($outside))->toBeTrue();
});
