<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Feature\Server;

use App\Enums\BackupStatus;
use App\Models\Backup;
use App\Models\Server;
use App\Services\Backups\DownloadLinkService;
use App\Services\Backups\InitiateBackupService;
use App\Services\Backups\ServerRestoreService;
use Mockery;
use MinePilot\Server\DaemonErrorMapper;
use MinePilot\Server\DaemonRepositories;
use MinePilot\Server\PelicanBackupGateway;
use MinePilot\Tests\FeatureTestCase;

/** Backup mapping and creation with mocked Pelican services. */
final class PelicanBackupGatewayTest extends FeatureTestCase
{
    public function test_to_info_maps_status_flags(): void
    {
        $gateway = $this->gateway(Mockery::mock(InitiateBackupService::class));

        $ok = (new Backup())->forceFill(['uuid' => 'u1', 'name' => 'a', 'bytes' => 5, 'status' => BackupStatus::Successful]);
        $running = (new Backup())->forceFill(['uuid' => 'u2', 'name' => 'b', 'bytes' => 0, 'status' => BackupStatus::InProgress]);

        $this->assertTrue($gateway->toInfo($ok)->isSuccessful);
        $this->assertTrue($gateway->toInfo($ok)->isCompleted);
        $this->assertFalse($gateway->toInfo($running)->isCompleted);
    }

    public function test_create_delegates_to_initiate_backup_service(): void
    {
        $server = Mockery::mock(Server::class)->makePartial();
        $service = Mockery::mock(InitiateBackupService::class);
        $service->shouldReceive('handle')->once()->with($server, 'before-plan')
            ->andReturn((new Backup())->forceFill(['uuid' => 'u3', 'name' => 'before-plan', 'bytes' => 0, 'status' => BackupStatus::InProgress]));

        $info = $this->gateway($service)->create($server, 'before-plan');

        $this->assertSame('u3', $info->uuid);
        $this->assertFalse($info->isCompleted);
    }

    private function gateway(InitiateBackupService $initiate): PelicanBackupGateway
    {
        return new PelicanBackupGateway(
            Mockery::mock(DaemonRepositories::class),
            new DaemonErrorMapper(),
            $initiate,
            Mockery::mock(DownloadLinkService::class),
            Mockery::mock(ServerRestoreService::class),
        );
    }
}
