<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Feature\Chat;

use App\Models\User;
use MinePilot\Agents\ProviderSource;
use MinePilot\Ai\Contracts\ProviderAdapter;
use MinePilot\Models\AiConnection;

/** Test double: one in-memory connection and a scripted adapter, no database and no network. */
final class FakeProviderSource extends ProviderSource
{
    public function __construct(private readonly ProviderAdapter $adapter, private readonly ?AiConnection $connection)
    {
    }

    public function connectionFor(User $user): ?AiConnection
    {
        return $this->connection;
    }

    public function adapterFor(AiConnection $connection): ProviderAdapter
    {
        return $this->adapter;
    }
}
