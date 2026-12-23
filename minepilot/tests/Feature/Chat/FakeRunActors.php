<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Feature\Chat;

use App\Models\Server;
use App\Models\User;
use MinePilot\Agents\RunActors;

/** Test double: hands the queued job the user and server of the fixture instead of loading them from the database. */
final class FakeRunActors extends RunActors
{
    public function __construct(private readonly User $actor, private readonly Server $target)
    {
    }

    public function user(int $id): ?User
    {
        return $id === $this->actor->id ? $this->actor : null;
    }

    public function server(int $id): ?Server
    {
        return $id === $this->target->id ? $this->target : null;
    }
}
