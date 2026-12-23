<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Fakes;

use App\Models\Server;
use App\Models\User;
use MinePilot\Enums\PowerAction;
use MinePilot\Access\PathGuard;
use MinePilot\Exceptions\GatewayFailure;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\Dto\BackupInfo;
use MinePilot\Server\Dto\FileEntry;
use MinePilot\Server\Dto\ServerResources;
use MinePilot\Server\GatewayPaths;
use RuntimeException;

/**
 * In-memory server for tests: a path => content map, recorded write operations and commands.
 * Paths are root-relative like the real gateway, e.g. "plugins/a.jar" (root is ""), and are checked by the
 * REAL PathGuard through GatewayPaths, so a caller that passes "/plugins" fails here exactly as in production.
 */
final class FakeServerGateway implements ServerGateway
{
    /** @var array<string, string> */
    public array $files = [];

    /** @var array<string, true> */
    public array $directories = [];

    /** @var list<string> */
    public array $commands = [];

    /** @var list<PowerAction> */
    public array $powerActions = [];

    /** @var list<array{url: string, directory: string, fileName: string}> */
    public array $pulls = [];

    /** @var list<array{root: string, from: string, to: string}> */
    public array $renames = [];

    /** @var list<string> */
    public array $decompressed = [];

    /** @var list<string> */
    public array $deleted = [];

    /** @var list<string> */
    public array $restoredBackups = [];

    /** @var array<string, BackupInfo> */
    public array $backups = [];

    /** @var list<string> */
    public array $writeLog = [];

    /** @var list<string> root-relative folders that were listed, in call order */
    public array $listLog = [];

    public ServerResources $resources;

    public bool $failBackups = false;

    /** @var array<string, int|null> path => the $maxBytes of its last read */
    public array $readLimits = [];

    private readonly GatewayPaths $paths;

    public function __construct()
    {
        $this->paths = new GatewayPaths(new PathGuard());
        $this->resources = new ServerResources('running');
    }

    public function put(string $path, string $content): self
    {
        $this->files[$this->norm($path)] = $content;

        return $this;
    }

    /** Makes every read or delete fail, like a node that stopped answering. */
    public bool $failReads = false;

    public bool $failDeletes = false;

    /** The node does not answer when a folder is listed. */
    public bool $failLists = false;

    /** The node says a delete worked, but the file stays. */
    public bool $ignoreDeletes = false;

    /** Runs when a power action is sent: how the server reacts at once. */
    public ?\Closure $onPower = null;

    /** The download arrives, but the node's answer does not. */
    public bool $timeoutPulls = false;

    /** What a pull delivers; null = "downloaded:<url>". */
    public ?string $pullContent = null;

    public function readFile(Server $s, string $path, ?int $maxBytes = null): string
    {
        if ($this->failReads) {
            throw new GatewayFailure('daemon_error');
        }
        $this->readLimits[$this->norm($path)] = $maxBytes;

        return $this->files[$this->norm($path)] ?? throw new RuntimeException('File not found: '.$path);
    }

    public function listDirectory(Server $s, string $path): array
    {
        if ($this->failLists) {
            throw new GatewayFailure('unreachable');
        }
        $folder = $this->norm($path);
        $this->listLog[] = $folder;
        if (! $this->fileExists($s, $folder)) {
            throw new GatewayFailure('not_found');
        }
        $prefix = $folder === '' ? '' : $folder.'/';
        $entries = [];

        foreach (array_keys($this->files) as $file) {
            if (! str_starts_with($file, $prefix)) {
                continue;
            }
            $rest = substr($file, strlen($prefix));
            $first = explode('/', $rest)[0];
            $isDir = str_contains($rest, '/');
            $entries[$first] = new FileEntry(
                $first,
                $prefix.$first,
                $isDir || (($entries[$first] ?? null)?->isDir ?? false),
                $isDir ? 0 : strlen($this->files[$file]),
            );
        }

        foreach (array_keys($this->directories) as $dir) {
            if (str_starts_with($dir, $prefix) && ! str_contains(substr($dir, strlen($prefix)), '/')) {
                $name = substr($dir, strlen($prefix));
                $entries[$name] ??= new FileEntry($name, $dir, true, 0);
            }
        }

        ksort($entries);

        return array_values($entries);
    }

    public function fileExists(Server $s, string $path): bool
    {
        $path = $this->norm($path);
        if ($path === '' || isset($this->files[$path]) || isset($this->directories[$path])) {
            return true;
        }
        foreach (array_keys($this->files) as $file) {
            if (str_starts_with($file, $path.'/')) {
                return true;
            }
        }

        return false;
    }

    public function resources(Server $s): ServerResources
    {
        return $this->resources;
    }

    public function listBackups(Server $s): array
    {
        return array_values($this->backups);
    }

    public function writeFile(Server $s, string $path, string $content): void
    {
        $this->writeLog[] = 'writeFile:'.$path;
        $this->put($path, $content);
    }

    public function createDirectory(Server $s, string $parent, string $name): void
    {
        $this->writeLog[] = 'createDirectory:'.$name;
        $this->directories[$this->join($parent, $name)] = true;
    }

    public function deleteFiles(Server $s, string $root, array $names): void
    {
        if ($this->failDeletes) {
            throw new GatewayFailure('daemon_error');
        }
        foreach ($names as $name) {
            $this->writeLog[] = 'deleteFiles:'.$name;
            if ($this->ignoreDeletes) {
                continue;
            }
            $target = $this->join($root, $name);
            unset($this->files[$target], $this->directories[$target]);
            foreach (array_keys($this->files) as $file) {
                if (str_starts_with($file, $target.'/')) {
                    unset($this->files[$file]);
                }
            }
            $this->deleted[] = $target;
        }
    }

    public function renameFile(Server $s, string $root, string $from, string $to): void
    {
        $this->writeLog[] = 'renameFile:'.$from;
        $source = $this->join($root, $from);
        $this->files[$this->join($root, $to)] = $this->files[$source] ?? throw new RuntimeException('File not found');
        unset($this->files[$source]);
        $this->renames[] = ['root' => $root, 'from' => $from, 'to' => $to];
    }

    public function decompress(Server $s, string $root, string $file): void
    {
        $this->writeLog[] = 'decompress:'.$file;
        $this->decompressed[] = $this->join($root, $file);
    }

    public function pullFromUrl(Server $s, string $url, string $directory, string $fileName): void
    {
        $this->writeLog[] = 'pullFromUrl:'.$url;
        $this->pulls[] = ['url' => $url, 'directory' => $directory, 'fileName' => $fileName];
        $this->put($this->join($directory, $fileName), $this->pullContent ?? 'downloaded:'.$url);
        if ($this->timeoutPulls) {
            throw new GatewayFailure('unreachable');
        }
    }

    public function sendCommand(Server $s, string $command): void
    {
        $this->writeLog[] = 'sendCommand:'.$command;
        $this->commands[] = $command;
    }

    public function power(Server $s, PowerAction $action): void
    {
        $this->writeLog[] = 'power:'.$action->value;
        $this->powerActions[] = $action;
        ($this->onPower ?? static fn () => null)();
    }

    public function createBackup(Server $s, string $name): BackupInfo
    {
        $this->writeLog[] = 'createBackup:'.$name;
        if ($this->failBackups) {
            throw new RuntimeException('Backup failed');
        }

        $backup = new BackupInfo('00000000-0000-4000-8000-'.str_pad((string) (count($this->backups) + 1), 12, '0', STR_PAD_LEFT), $name, true, true);
        $this->backups[$backup->uuid] = $backup;

        return $backup;
    }

    public function restoreBackup(Server $s, string $backupUuid, User $actor): void
    {
        $this->writeLog[] = 'restoreBackup:'.$backupUuid;
        $this->restoredBackups[] = $backupUuid;
    }

    private function norm(string $path): string
    {
        return $this->paths->allowed($path);
    }

    private function join(string $root, string $name): string
    {
        return $this->paths->child($root, $name);
    }
}
