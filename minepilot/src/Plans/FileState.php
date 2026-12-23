<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use App\Models\Server;
use MinePilot\Server\Contracts\ServerGateway;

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

    /** sha256 of the current content, or null when the file does not exist. */
    public function sha256Of(Server $server, string $path): ?string
    {
        $content = $this->content($server, $path);

        return $content === null ? null : $this->sha256($content);
    }
}
