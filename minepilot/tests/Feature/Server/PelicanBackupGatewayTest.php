<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Feature\Server;

use App\Models\Backup;
use App\Models\BackupHost;
use App\Models\Server;
use App\Models\User;
use App\Repositories\Daemon\DaemonBackupRepository;
use App\Services\Backups\DownloadLinkService;
use App\Services\Backups\InitiateBackupService;
use App\Services\Backups\ServerRestoreService;
use Illuminate\Http\Client\ConnectionException;
use Mockery;
use MinePilot\Exceptions\GatewayFailure;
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

        $ok = (new Backup())->forceFill(['uuid' => 'u1', 'name' => 'a', 'bytes' => 5, 'is_successful' => true, 'completed_at' => now()]);
        $running = (new Backup())->forceFill(['uuid' => 'u2', 'name' => 'b', 'bytes' => 0]);

        $this->assertTrue($gateway->toInfo($ok)->isSuccessful);
        $this->assertTrue($gateway->toInfo($ok)->isCompleted);
        $this->assertFalse($gateway->toInfo($running)->isCompleted);
    }

    public function test_create_delegates_to_initiate_backup_service(): void
    {
        $server = Mockery::mock(Server::class)->makePartial();
        $service = Mockery::mock(InitiateBackupService::class);
        // An empty list would make the node skip everything in .pelicanignore.
        $service->shouldReceive('setIgnoredFiles')->once()->with(['/.minepilot-ignore-nothing'])->andReturnSelf();
        $service->shouldReceive('handle')->once()->with($server, 'before-plan')
            ->andReturn((new Backup())->forceFill(['uuid' => 'u3', 'name' => 'before-plan', 'bytes' => 0]));

        $info = $this->gateway($service)->create($server, 'before-plan');

        $this->assertSame('u3', $info->uuid);
        $this->assertFalse($info->isCompleted);
    }

    public function test_a_restore_the_node_did_not_take_frees_the_server_again(): void
    {
        $server = Server::factory()->create();
        $host = BackupHost::query()->first() ?? BackupHost::query()->create(['name' => 'w', 'schema' => 'wings', 'configuration' => []]);
        $backup = Backup::factory()->create(['server_id' => $server->id, 'backup_host_id' => $host->id, 'completed_at' => now(), 'is_successful' => true]);
        $daemon = Mockery::mock(DaemonBackupRepository::class);
        $daemon->shouldReceive('restore')->once()->andThrow(new ConnectionException('down'));
        $repositories = Mockery::mock(DaemonRepositories::class);
        $repositories->shouldReceive('backups')->andReturn($daemon);
        $links = Mockery::mock(DownloadLinkService::class);
        $links->shouldReceive('handle')->andReturn('https://node.example/backup');
        $gateway = new PelicanBackupGateway($repositories, new DaemonErrorMapper(), Mockery::mock(InitiateBackupService::class), $links, app(ServerRestoreService::class));

        try {
            $gateway->restore($server, (string) $backup->uuid, User::query()->findOrFail($server->owner_id));
            $this->fail('The restore must report the failure.');
        } catch (GatewayFailure) {
            $this->assertNull($server->fresh()->status);
            $this->assertNull($server->status);
        }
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
