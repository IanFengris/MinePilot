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
 * Public paths are root-relative (see GatewayPaths); the leading "/" is added only for the daemon call.
 * Every path goes through PathGuard::assertAllowed and every name is validated before it is sent.
 * Daemon errors become MinePilotExceptions. Never decides permissions: callers must already have checked them.
 */
final class PelicanServerGateway implements ServerGateway
{
    private const MS_PER_SECOND = 1000;

    private const HTTP_FIRST_ERROR = 400;

    private const HTTP_BAD_GATEWAY = 502;

    private readonly GatewayPaths $paths;

    public function __construct(
        private readonly DaemonRepositories $repositories,
        private readonly DaemonErrorMapper $errors,
        private readonly PelicanBackupGateway $backups,
        PathGuard $guard,
    ) {
        $this->paths = new GatewayPaths($guard);
    }

    public function readFile(Server $s, string $path, ?int $maxBytes = null): string
    {
        $rel = $this->paths->allowed($path);
        $limit = $maxBytes ?? (int) config('minepilot.max_file_read_bytes');
        $entry = $this->find($s, $rel) ?? throw new GatewayFailure('not_found');

        if ($entry->isDir) {
            throw new GatewayFailure('is_directory');
        }
        if ($entry->size > $limit) {
            throw new FileTooLarge($entry->size, $limit);
        }

        // The limit is passed on too, so a file that grew meanwhile still aborts early.
        return $this->errors->run(
            fn (): string => $this->repositories->files($s)->getContent($this->paths->daemon($rel), $limit),
            $entry->size,
            $limit,
        );
    }

    public function listDirectory(Server $s, string $path): array
    {
        $rel = $this->paths->allowed($path);
        $raw = $this->errors->run(fn (): array => $this->repositories->files($s)->getDirectory($this->paths->daemon($rel)));
        if (isset($raw['error'])) {
            throw new GatewayFailure('not_found');
        }

        return array_values(array_map(fn (array $e): FileEntry => $this->toEntry($rel, $e), $raw));
    }

    public function fileExists(Server $s, string $path): bool
    {
        $rel = $this->paths->allowed($path);
        try {
            return $rel === '' || $this->find($s, $rel) !== null;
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
        $daemonPath = $this->paths->daemon($this->paths->allowed($path));
        $this->errors->run(fn () => $this->repositories->files($s)->putContent($daemonPath, $content));
    }

    public function createDirectory(Server $s, string $parent, string $name): void
    {
        $parentRel = $this->paths->allowed($parent);
        $this->paths->child($parentRel, $name);
        // Pelican argument order is (name, path).
        $this->errors->run(fn () => $this->repositories->files($s)->createDirectory($name, $this->paths->daemon($parentRel)));
    }

    public function deleteFiles(Server $s, string $root, array $names): void
    {
        $rootRel = $this->paths->allowed($root);
        $names = array_values($names);
        foreach ($names as $name) {
            $this->paths->child($rootRel, $name);
        }
        $this->errors->run(fn () => $this->repositories->files($s)->deleteFiles($this->paths->daemon($rootRel), $names));
    }

    public function renameFile(Server $s, string $root, string $from, string $to): void
    {
        $rootRel = $this->paths->allowed($root);
        $this->paths->child($rootRel, $from);
        $this->paths->child($rootRel, $to);
        $this->errors->run(fn () => $this->repositories->files($s)->renameFiles($this->paths->daemon($rootRel), [['from' => $from, 'to' => $to]]));
    }

    public function decompress(Server $s, string $root, string $file): void
    {
        $rootRel = $this->paths->allowed($root);
        $this->paths->child($rootRel, $file);
        $this->errors->run(fn () => $this->repositories->files($s)->decompressFile($this->paths->daemon($rootRel), $file));
    }

    public function pullFromUrl(Server $s, string $url, string $directory, string $fileName): void
    {
        // SECURITY: the caller validated $url with SafeHttp rules; Wings fetches it itself.
        $dirRel = $this->paths->allowed($directory);
        $this->paths->child($dirRel, $fileName);
        $this->errors->run(fn () => $this->repositories->files($s)->pull($url, $this->paths->daemon($dirRel), ['filename' => $fileName, 'foreground' => true]));
    }

    public function sendCommand(Server $s, string $command): void
    {
        // send() lives on the model, not on a daemon repository, and unlike those it never throws on a
        // refused request: without this check a command to a stopped server would be reported as run.
        $status = $this->errors->run(fn (): int => $s->send($command)->getStatusCode());
        if ($status >= self::HTTP_FIRST_ERROR) {
            throw new GatewayFailure($status === self::HTTP_BAD_GATEWAY ? 'server_offline' : 'daemon_error');
        }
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

    /** Finds one entry by listing its parent folder (Wings has no stat call). $rel is already normalized. */
    private function find(Server $s, string $rel): ?FileEntry
    {
        $name = $this->paths->basename($rel);
        foreach ($this->listDirectory($s, $this->paths->parent($rel)) as $entry) {
            if ($entry->name === $name) {
                return $entry;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $e */
    private function toEntry(string $dirRel, array $e): FileEntry
    {
        $name = (string) ($e['name'] ?? '');
        try {
            $modified = isset($e['modified']) ? CarbonImmutable::parse((string) $e['modified']) : null;
        } catch (Throwable) {
            $modified = null;
        }

        return new FileEntry($name, $this->paths->listed($dirRel, $name), (bool) ($e['directory'] ?? false), (int) ($e['size'] ?? 0), $modified);
    }
}
