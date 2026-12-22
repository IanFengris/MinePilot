<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Server\Contracts;

use App\Models\Server;
use App\Models\User;
use MinePilot\Enums\PowerAction;
use MinePilot\Server\Dto\BackupInfo;
use MinePilot\Server\Dto\FileEntry;
use MinePilot\Server\Dto\ServerResources;

/**
 * Frozen contract (plan section 7). The ONLY access to Wings.
 * Write methods may be called only by PlanExecutor, BackupService and RollbackService.
 */
interface ServerGateway
{
    // ---- read ----

    public function readFile(Server $s, string $path): string;

    /** @return list<FileEntry> */
    public function listDirectory(Server $s, string $path): array;

    public function fileExists(Server $s, string $path): bool;

    public function resources(Server $s): ServerResources;

    /** @return list<BackupInfo> */
    public function listBackups(Server $s): array;

    // ---- write ----

    public function writeFile(Server $s, string $path, string $content): void;

    public function createDirectory(Server $s, string $parent, string $name): void;

    /** @param list<string> $names */
    public function deleteFiles(Server $s, string $root, array $names): void;

    public function renameFile(Server $s, string $root, string $from, string $to): void;

    public function decompress(Server $s, string $root, string $file): void;

    public function pullFromUrl(Server $s, string $url, string $directory, string $fileName): void;

    public function sendCommand(Server $s, string $command): void;

    public function power(Server $s, PowerAction $action): void;

    public function createBackup(Server $s, string $name): BackupInfo;

    public function restoreBackup(Server $s, string $backupUuid, User $actor): void;
}
