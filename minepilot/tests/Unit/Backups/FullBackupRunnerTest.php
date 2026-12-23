<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use App\Models\Server;
use Carbon\CarbonImmutable;
use MinePilot\Backups\FullBackupRunner;
use MinePilot\Exceptions\BackupFailed;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\Dto\BackupInfo;
use MinePilot\Tests\Fakes\RecordingSleeper;

function runnerWith(BackupInfo $created, array $listings, RecordingSleeper $sleeper): FullBackupRunner
{
    $gateway = Mockery::mock(ServerGateway::class);
    $gateway->shouldReceive('createBackup')->andReturn($created);
    $gateway->shouldReceive('listBackups')->andReturnUsing(function () use (&$listings, $created) {
        return [array_shift($listings) ?? $created];
    });

    return new FullBackupRunner($gateway, $sleeper);
}

test('test_waits_until_the_backup_is_completed', function () {
    $sleeper = new RecordingSleeper();
    $running = new BackupInfo('u1', 'n', false, false, 0, CarbonImmutable::now());
    $done = new BackupInfo('u1', 'n', true, true);

    $uuid = runnerWith($running, [$running, $done], $sleeper)->run(new Server(), 'n');

    expect($uuid)->toBe('u1')->and($sleeper->slept)->toHaveCount(1);
});

test('test_gives_up_after_the_configured_wait', function () {
    config(['minepilot.backup_wait_seconds' => 20, 'minepilot.backup_poll_seconds' => 5]);
    $sleeper = new RecordingSleeper();
    $running = new BackupInfo('u1', 'n', false, false);

    expect(fn () => runnerWith($running, [], $sleeper)->run(new Server(), 'n'))->toThrow(BackupFailed::class);
    expect(array_sum($sleeper->slept))->toBe(20);
});

test('test_a_failed_backup_throws', function () {
    $failed = new BackupInfo('u1', 'n', true, false);

    expect(fn () => runnerWith($failed, [], new RecordingSleeper())->run(new Server(), 'n'))->toThrow(BackupFailed::class);
});
