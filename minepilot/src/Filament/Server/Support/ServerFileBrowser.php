<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Server\Support;

use App\Models\Server;
use App\Models\User;
use MinePilot\Access\AccessGuard;
use MinePilot\Access\PathGuard;
use MinePilot\Attachments\AttachmentKind;
use MinePilot\Attachments\AttachmentTypes;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Exceptions\PathNotAllowed;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\Dto\FileEntry;

/**
 * The listing behind "Pick from server files": folders and attachable text files. Read-only.
 * SECURITY: needs file_read, and denied paths are left out.
 */
final class ServerFileBrowser
{
    private const MAX_ENTRIES = 200;

    public function __construct(
        private readonly AccessGuard $access,
        private readonly PathGuard $paths,
        private readonly ServerGateway $gateway,
        private readonly AttachmentTypes $types,
    ) {
    }

    /**
     * @return list<FileEntry> folders first, then files, each by name
     *
     * @throws MinePilotException
     */
    public function entries(User $user, Server $server, string $folder): array
    {
        $this->access->assertCanRead($user, $server, $folder);
        $entries = array_values(array_filter(
            $this->gateway->listDirectory($server, $this->paths->normalize($folder)),
            fn (FileEntry $entry): bool => $this->allowed($entry->path)
                && ($entry->isDir || $this->types->kindFor($entry->name) === AttachmentKind::Text),
        ));
        usort($entries, static fn (FileEntry $a, FileEntry $b): int => [! $a->isDir, $a->name] <=> [! $b->isDir, $b->name]);

        return array_slice($entries, 0, self::MAX_ENTRIES);
    }

    /** The folder above; "" is the server root. */
    public function parent(string $folder): string
    {
        $slash = strrpos($folder, '/');

        return $slash === false ? '' : substr($folder, 0, $slash);
    }

    private function allowed(string $path): bool
    {
        try {
            $this->paths->assertAllowed($path);

            return true;
        } catch (PathNotAllowed) {
            return false;
        }
    }
}
