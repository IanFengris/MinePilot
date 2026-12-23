<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use App\Models\Server;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\Dto\FileEntry;

/**
 * Read-only view of a server file used by step handlers for previews and verification.
 * Paths are root-relative (ServerGateway convention). Never mutates the server.
 */
final class FileState
{
    public function __construct(private readonly ServerGateway $gateway)
    {
    }

    public function exists(Server $server, string $path): bool
    {
        return $this->gateway->fileExists($server, $path);
    }

    /** Current content, or null when the file does not exist. */
    public function content(Server $server, string $path): ?string
    {
        return $this->exists($server, $path) ? $this->gateway->readFile($server, $path) : null;
    }

    public function sha256(string $content): string
    {
        return hash('sha256', $content);
    }

    /**
     * Fingerprint of files or folders a plan removes or unpacks, so a target changed after approval is noticed.
     * shortcut: a folder counts as its entry names and a file over the read limit as size and time; list folders
     * recursively if edits deep inside a folder must stop a plan too (live worlds change all the time).
     *
     * @param  list<string>  $paths
     */
    public function fingerprint(Server $server, array $paths): string
    {
        return $this->sha256(implode("\n", array_map(fn (string $path): string => $this->mark($server, $path), $paths)));
    }

    private function mark(Server $server, string $path): string
    {
        $slash = strrpos($path, '/');
        foreach ($this->gateway->listDirectory($server, $slash === false ? '' : substr($path, 0, $slash)) as $entry) {
            if ($entry->path !== $path) {
                continue;
            }
            if ($entry->isDir) {
                $names = array_map(static fn (FileEntry $child): string => $child->name, $this->gateway->listDirectory($server, $path));
                sort($names, SORT_STRING);

                return 'folder:'.implode('/', $names);
            }

            return $entry->size <= (int) config('minepilot.max_file_read_bytes')
                ? 'file:'.$this->sha256($this->gateway->readFile($server, $path))
                : 'file:'.$entry->size.':'.$entry->modifiedAt?->getTimestamp();
        }

        return 'missing';
    }

    /** sha256 of the current content, or null when the file does not exist. */
    public function sha256Of(Server $server, string $path): ?string
    {
        $content = $this->content($server, $path);

        return $content === null ? null : $this->sha256($content);
    }
}
