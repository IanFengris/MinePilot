<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Server\Support;

use App\Models\Server;
use App\Models\User;

/**
 * Who is looking at which server, for one Livewire request. Not final on purpose: tests replace it.
 * SECURITY: the server is looked up among the user's own servers; the id alone is never trusted (rule 9.3).
 */
class AssistantContext
{
    private const HTTP_FORBIDDEN = 403;
    private const HTTP_NOT_FOUND = 404;

    public function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, self::HTTP_FORBIDDEN);

        return $user;
    }

    public function server(int $serverId): Server
    {
        $server = $this->user()->accessibleServers()->whereKey($serverId)->first();
        abort_unless($server instanceof Server, self::HTTP_NOT_FOUND);

        return $server;
    }
}
