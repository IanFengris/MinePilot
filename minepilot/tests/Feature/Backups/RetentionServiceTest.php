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
    $fresh = snapshotRow($change, 10, now()->subDay()->toDateTimeString());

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
    $second = snapshotRow($change, $mb, now()->subHours(2)->toDateTimeString());

    app(RetentionService::class)->pruneServer($change->server_id);

    expect(FileSnapshot::query()->find($first->id))->toBeNull()
        ->and(FileSnapshot::query()->find($second->id))->not->toBeNull();
});
