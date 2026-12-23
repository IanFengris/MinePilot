<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Feature\Server;

use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use App\Repositories\Daemon\DaemonServerRepository;
use App\Services\Backups\DownloadLinkService;
use App\Services\Backups\InitiateBackupService;
use App\Services\Backups\ServerRestoreService;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Mockery;
use Mockery\MockInterface;
use MinePilot\Access\PathGuard;
use MinePilot\Enums\PowerAction;
use MinePilot\Exceptions\FileTooLarge;
use MinePilot\Exceptions\GatewayFailure;
use MinePilot\Exceptions\PathNotAllowed;
use MinePilot\Server\DaemonErrorMapper;
use MinePilot\Server\DaemonRepositories;
use MinePilot\Server\PelicanBackupGateway;
use MinePilot\Server\PelicanServerGateway;
use MinePilot\Tests\FeatureTestCase;

/** Daemon repositories and Pelican services are mocked; the REAL PathGuard is used (it is final). No Wings is contacted. */
final class PelicanServerGatewayTest extends FeatureTestCase
{
    private DaemonRepositories&MockInterface $repos;

    private DaemonFileRepository&MockInterface $files;

    private PelicanServerGateway $gateway;

    private Server $server;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = Mockery::mock(DaemonFileRepository::class);
        $this->repos = Mockery::mock(DaemonRepositories::class);
        $this->repos->shouldReceive('files')->andReturn($this->files);
        $errors = new DaemonErrorMapper();
        $backups = new PelicanBackupGateway(
            $this->repos,
            $errors,
            Mockery::mock(InitiateBackupService::class),
            Mockery::mock(DownloadLinkService::class),
            Mockery::mock(ServerRestoreService::class),
        );
        $this->gateway = new PelicanServerGateway($this->repos, $errors, $backups, new PathGuard());
        $this->server = Mockery::mock(Server::class)->makePartial();
    }

    public function test_every_write_rejects_traversal_before_calling_the_daemon(): void
    {
        $this->files->shouldNotReceive('putContent');
        $this->files->shouldNotReceive('deleteFiles');
        $this->files->shouldNotReceive('renameFiles');

        foreach ([
            fn () => $this->gateway->writeFile($this->server, '../etc/passwd', 'x'),
            fn () => $this->gateway->deleteFiles($this->server, 'plugins', ['../../x']),
            fn () => $this->gateway->renameFile($this->server, '', 'a', '../b'),
            fn () => $this->gateway->writeFile($this->server, '.pelican/token', 'x'),
            fn () => $this->gateway->deleteFiles($this->server, 'plugins', ['/etc/x']),
            fn () => $this->gateway->renameFile($this->server, 'plugins', 'a/../b', 'c'),
            fn () => $this->gateway->readFile($this->server, '/plugins/a.jar'),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected PathNotAllowed');
            } catch (PathNotAllowed) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_write_file_uses_normalized_absolute_path(): void
    {
        $this->files->shouldReceive('putContent')->once()->with('/plugins/a.yml', 'hello');

        $this->gateway->writeFile($this->server, 'plugins/a.yml', 'hello');
    }

    public function test_create_directory_passes_name_before_path(): void
    {
        $this->files->shouldReceive('createDirectory')->once()->with('backups', '/plugins');

        $this->gateway->createDirectory($this->server, 'plugins', 'backups');
    }

    public function test_rename_uses_from_to_pairs(): void
    {
        $this->files->shouldReceive('renameFiles')->once()->with('/plugins', [['from' => 'a.jar', 'to' => 'b.jar']]);

        $this->gateway->renameFile($this->server, 'plugins', 'a.jar', 'b.jar');
    }

    public function test_send_command_calls_send_on_the_model(): void
    {
        $this->server->shouldReceive('send')->once()->with('say hi')->andReturn(new PsrResponse(204));

        $this->gateway->sendCommand($this->server, 'say hi');
    }

    public function test_send_command_fails_when_the_daemon_refuses_it(): void
    {
        $this->server->shouldReceive('send')->once()->andReturn(new PsrResponse(502));

        $this->expectException(GatewayFailure::class);
        $this->gateway->sendCommand($this->server, 'say hi');
    }

    public function test_power_uses_the_action_value(): void
    {
        $repo = Mockery::mock(DaemonServerRepository::class);
        $repo->shouldReceive('power')->once()->with('restart');
        $this->repos->shouldReceive('server')->andReturn($repo);

        $this->gateway->power($this->server, PowerAction::Restart);
    }

    public function test_list_directory_maps_entries(): void
    {
        $this->files->shouldReceive('getDirectory')->with('/plugins')->andReturn([
            ['name' => 'a.jar', 'directory' => false, 'size' => 12, 'modified' => '2026-01-02T03:04:05+00:00'],
            ['name' => 'cfg', 'directory' => true, 'size' => 4096],
        ]);

        $entries = $this->gateway->listDirectory($this->server, 'plugins');

        $this->assertSame('plugins/a.jar', $entries[0]->path);
        $this->assertSame(12, $entries[0]->size);
        $this->assertNotNull($entries[0]->modifiedAt);
        $this->assertTrue($entries[1]->isDir);
    }

    public function test_read_file_refuses_files_above_the_configured_limit(): void
    {
        config()->set('minepilot.max_file_read_bytes', 100);
        $this->files->shouldReceive('getDirectory')->with('/')->andReturn([['name' => 'big.log', 'directory' => false, 'size' => 101]]);
        $this->files->shouldNotReceive('getContent');

        $this->expectException(FileTooLarge::class);
        $this->gateway->readFile($this->server, 'big.log');
    }

    public function test_read_file_limit_can_be_raised_per_call(): void
    {
        config()->set('minepilot.max_file_read_bytes', 100);
        $this->files->shouldReceive('getDirectory')->with('/')->andReturn([['name' => 'big.log', 'directory' => false, 'size' => 101]]);
        $this->files->shouldReceive('getContent')->once()->with('/big.log', 200)->andReturn('hello');

        $this->assertSame('hello', $this->gateway->readFile($this->server, 'big.log', 200));
    }

    public function test_read_file_returns_content_within_limit(): void
    {
        config()->set('minepilot.max_file_read_bytes', 100);
        $this->files->shouldReceive('getDirectory')->with('/')->andReturn([['name' => 'a.txt', 'directory' => false, 'size' => 5]]);
        $this->files->shouldReceive('getContent')->once()->with('/a.txt', 100)->andReturn('hello');

        $this->assertSame('hello', $this->gateway->readFile($this->server, 'a.txt'));
    }

    public function test_file_exists_checks_the_parent_listing(): void
    {
        $this->files->shouldReceive('getDirectory')->with('/plugins')->andReturn([['name' => 'a.jar', 'directory' => false, 'size' => 1]]);

        $this->assertTrue($this->gateway->fileExists($this->server, 'plugins/a.jar'));
        $this->assertFalse($this->gateway->fileExists($this->server, 'plugins/b.jar'));
    }

    public function test_file_exists_is_false_when_parent_is_missing(): void
    {
        $this->files->shouldReceive('getDirectory')->andThrow(new RequestException(new Response(new PsrResponse(404))));

        $this->assertFalse($this->gateway->fileExists($this->server, 'nope/a.jar'));
    }

    public function test_resources_maps_utilization(): void
    {
        $repo = Mockery::mock(DaemonServerRepository::class);
        $repo->shouldReceive('getDetails')->andReturn([
            'state' => 'running',
            'utilization' => ['cpu_absolute' => 12.5, 'memory_bytes' => 100, 'memory_limit_bytes' => 200, 'disk_bytes' => 300, 'uptime' => 5000],
        ]);
        $this->repos->shouldReceive('server')->andReturn($repo);

        $r = $this->gateway->resources($this->server);

        $this->assertTrue($r->isRunning());
        $this->assertSame(5, $r->uptimeSeconds);
        $this->assertSame(200, $r->memoryLimitBytes);
    }

    public function test_daemon_http_errors_become_friendly_exceptions(): void
    {
        $this->files->shouldReceive('putContent')->andThrow(new RequestException(new Response(new PsrResponse(500, [], 'secret path /x'))));

        try {
            $this->gateway->writeFile($this->server, 'a', 'x');
            $this->fail('Expected GatewayFailure');
        } catch (GatewayFailure $e) {
            $this->assertSame('daemon_error', $e->reason);
            $this->assertStringNotContainsString('secret', $e->getMessage());
        }
    }

    public function test_connection_errors_become_unreachable(): void
    {
        $this->files->shouldReceive('putContent')->andThrow(new ConnectionException('timeout'));

        try {
            $this->gateway->writeFile($this->server, 'a', 'x');
            $this->fail('Expected GatewayFailure');
        } catch (GatewayFailure $e) {
            $this->assertSame('unreachable', $e->reason);
        }
    }

    public function test_root_relative_paths_work_for_read_list_and_delete(): void
    {
        config()->set('minepilot.max_file_read_bytes', 100);
        $this->files->shouldReceive('getDirectory')->with('/')->andReturn([['name' => 'server.properties', 'directory' => false, 'size' => 3]]);
        $this->files->shouldReceive('getDirectory')->with('/plugins')->andReturn([['name' => 'a.jar', 'directory' => false, 'size' => 1]]);
        $this->files->shouldReceive('getContent')->once()->with('/server.properties', 100)->andReturn('a=b');
        $this->files->shouldReceive('deleteFiles')->once()->with('/plugins', ['a.jar']);

        $this->assertSame('a=b', $this->gateway->readFile($this->server, 'server.properties'));
        $this->assertSame('plugins/a.jar', $this->gateway->listDirectory($this->server, 'plugins')[0]->path);
        $this->gateway->deleteFiles($this->server, 'plugins', ['a.jar']);
    }

    public function test_nested_files_can_be_read_and_listed_paths_can_be_passed_back(): void
    {
        config()->set('minepilot.max_file_read_bytes', 100);
        $this->files->shouldReceive('getDirectory')->with('/plugins')->andReturn([['name' => 'a.yml', 'directory' => false, 'size' => 2]]);
        $this->files->shouldReceive('getContent')->once()->with('/plugins/a.yml', 100)->andReturn('ok');

        $entry = $this->gateway->listDirectory($this->server, 'plugins')[0];

        $this->assertSame('ok', $this->gateway->readFile($this->server, $entry->path));
    }

    public function test_the_container_root_is_listed_with_an_empty_path(): void
    {
        $this->files->shouldReceive('getDirectory')->once()->with('/')->andReturn([]);

        $this->assertSame([], $this->gateway->listDirectory($this->server, ''));
    }

    public function test_a_wings_style_absolute_path_outside_the_root_is_refused(): void
    {
        $this->files->shouldNotReceive('getDirectory');

        $this->expectException(PathNotAllowed::class);
        $this->gateway->listDirectory($this->server, '/plugins');
    }

    public function test_file_too_large_from_the_daemon_carries_real_numbers(): void
    {
        config()->set('minepilot.max_file_read_bytes', 100);
        $this->files->shouldReceive('getDirectory')->with('/')->andReturn([['name' => 'a.log', 'directory' => false, 'size' => 50]]);
        $this->files->shouldReceive('getContent')->andThrow(new FileSizeTooLargeException());

        try {
            $this->gateway->readFile($this->server, 'a.log');
            $this->fail('Expected FileTooLarge');
        } catch (FileTooLarge $e) {
            $this->assertSame(50, $e->size);
            $this->assertSame(100, $e->limit);
        }
    }
}

/** Stand-in for Pelican's exception; DaemonErrorMapper matches it by short class name. */
final class FileSizeTooLargeException extends \Exception
{
}
