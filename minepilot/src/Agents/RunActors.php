<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use App\Models\Server;
use App\Models\User;

/**
 * Loads the user and the server a queued job belongs to. Not final on purpose: tests replace it.
 * Never decides who may do what (AccessGuard does).
 */
class RunActors
{
    public function user(int $id): ?User
    {
        return User::query()->find($id);
    }

    public function server(int $id): ?Server
    {
        return Server::query()->find($id);
    }
}
