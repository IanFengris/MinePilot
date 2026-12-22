<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Server;

use App\Models\Server;
use App\Models\User;
use Carbon\CarbonImmutable;
use MinePilot\Access\PathGuard;
use MinePilot\Enums\PowerAction;
use MinePilot\Exceptions\FileTooLarge;
use MinePilot\Exceptions\GatewayFailure;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\Dto\BackupInfo;
use MinePilot\Server\Dto\FileEntry;
use MinePilot\Server\Dto\ServerResources;
use Throwable;

/**
 * The only class that talks to Wings (through Pelican's daemon repositories).
 * Every path goes through PathGuard::normalize first; daemon errors become MinePilotExceptions.
 * Never decides permissions: callers (PlanExecutor, tools) must already have checked them.
 */
final class PelicanServerGateway implements ServerGateway
{
    private const MS_PER_SECOND = 1000;

    public function __construct(
        private readonly DaemonRepositories $repositories,
        private readonly DaemonErrorMapper $errors,
        private readonly PelicanBackupGateway $backups,
        private readonly PathGuard $guard,
    ) {
    }

    public function readFile(Server $s, string $path): string
    {
        $path = $this->path($path);
        $limit = (int) config('minepilot.max_file_read_bytes');
        $entry = $this->find($s, $path) ?? throw new GatewayFailure('not_found');

        if ($entry->isDir) {
            throw new GatewayFailure('is_directory');
        }
        if ($entry->size > $limit) {
            throw new FileTooLarge($entry->size, $limit);
        }

        // The limit is passed on too, so a file that grew meanwhile still aborts early.
        return $this->errors->run(fn (): string => $this->repositories->files($s)->getContent($path, $limit));
    }

    public function listDirectory(Server $s, string $path): array
    {
        $path = $this->path($path);
        $raw = $this->errors->run(fn (): array => $this->repositories->files($s)->getDirectory($path));
        if (isset($raw['error'])) {
            throw new GatewayFailure('not_found');
        }

        return array_values(array_map(fn (array $e): FileEntry => $this->toEntry($path, $e), $raw));
    }

    public function fileExists(Server $s, string $path): bool
    {
        $path = $this->path($path);
        try {
            return $path === '/' || $this->find($s, $path) !== null;
        } catch (GatewayFailure $e) {
            // A missing parent folder simply means the file does not exist.
            if ($e->reason === 'not_found') {
                return false;
            }
            throw $e;
        }
    }

    public function resources(Server $s): ServerResources
    {
        $d = $this->errors->run(fn (): array => $this->repositories->server($s)->getDetails());
        $u = is_array($d['utilization'] ?? null) ? $d['utilization'] : [];

        return new ServerResources(
            (string) ($d['state'] ?? 'unknown'),
            (float) ($u['cpu_absolute'] ?? 0),
            (int) ($u['memory_bytes'] ?? 0),
            (int) ($u['memory_limit_bytes'] ?? 0),
            (int) ($u['disk_bytes'] ?? 0),
            intdiv((int) ($u['uptime'] ?? 0), self::MS_PER_SECOND),
        );
    }

    public function listBackups(Server $s): array
    {
        return $this->backups->list($s);
    }

    public function writeFile(Server $s, string $path, string $content): void
    {
        $path = $this->path($path);
        $this->errors->run(fn () => $this->repositories->files($s)->putContent($path, $content));
    }

    public function createDirectory(Server $s, string $parent, string $name): void
    {
        $parent = $this->path($parent);
        $this->path($this->join($parent, $name));
        // Pelican argument order is (name, path).
        $this->errors->run(fn () => $this->repositories->files($s)->createDirectory($name, $parent));
    }

    public function deleteFiles(Server $s, string $root, array $names): void
    {
        $root = $this->path($root);
        foreach ($names as $name) {
            $this->path($this->join($root, $name));
        }
        $this->errors->run(fn () => $this->repositories->files($s)->deleteFiles($root, array_values($names)));
    }

    public function renameFile(Server $s, string $root, string $from, string $to): void
    {
        $root = $this->path($root);
        $this->path($this->join($root, $from));
        $this->path($this->join($root, $to));
        $this->errors->run(fn () => $this->repositories->files($s)->renameFiles($root, [['from' => $from, 'to' => $to]]));
    }

    public function decompress(Server $s, string $root, string $file): void
    {
        $root = $this->path($root);
        $this->path($this->join($root, $file));
        $this->errors->run(fn () => $this->repositories->files($s)->decompressFile($root, $file));
    }

    public function pullFromUrl(Server $s, string $url, string $directory, string $fileName): void
    {
        // SECURITY: the caller validated $url with SafeHttp rules; Wings fetches it itself.
        $directory = $this->path($directory);
        $this->path($this->join($directory, $fileName));
        $this->errors->run(fn () => $this->repositories->files($s)->pull($url, $directory, ['filename' => $fileName, 'foreground' => true]));
    }

    public function sendCommand(Server $s, string $command): void
    {
        // send() lives on the model, not on a daemon repository.
        $this->errors->run(fn () => $s->send($command));
    }

    public function power(Server $s, PowerAction $action): void
    {
        $this->errors->run(fn () => $this->repositories->server($s)->power($action->value));
    }

    public function createBackup(Server $s, string $name): BackupInfo
    {
        return $this->backups->create($s, $name);
    }

    public function restoreBackup(Server $s, string $backupUuid, User $actor): void
    {
        $this->backups->restore($s, $backupUuid, $actor);
    }

    /** Normalises through PathGuard and returns an absolute path for the daemon. */
    private function path(string $path): string
    {
        return '/'.ltrim($this->guard->normalize($path), '/');
    }

    private function join(string $root, string $name): string
    {
        return rtrim($root, '/').'/'.ltrim($name, '/');
    }

    /** Finds one entry by listing its parent folder (Wings has no stat call). */
    private function find(Server $s, string $path): ?FileEntry
    {
        $parent = dirname($path);
        $name = basename($path);
        foreach ($this->listDirectory($s, $parent) as $entry) {
            if ($entry->name === $name) {
                return $entry;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $e */
    private function toEntry(string $dir, array $e): FileEntry
    {
        $name = (string) ($e['name'] ?? '');
        try {
            $modified = isset($e['modified']) ? CarbonImmutable::parse((string) $e['modified']) : null;
        } catch (Throwable) {
            $modified = null;
        }

        return new FileEntry($name, $this->join($dir, $name), (bool) ($e['directory'] ?? false), (int) ($e['size'] ?? 0), $modified);
    }
}
