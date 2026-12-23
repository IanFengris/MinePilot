<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use App\Models\User;
use MinePilot\Ai\Contracts\ProviderAdapter;
use MinePilot\Ai\ProviderFactory;
use MinePilot\Connections\ConnectionService;
use MinePilot\Models\AiConnection;

/**
 * Finds the user's own default AI connection and builds its adapter. Not final on purpose: tests replace it
 * with a FakeProviderAdapter. SECURITY: there is no fallback to anyone else's connection (plan R4).
 */
class ProviderSource
{
    public function __construct(
        private readonly ConnectionService $connections,
        private readonly ProviderFactory $factory,
    ) {
    }

    public function connectionFor(User $user): ?AiConnection
    {
        return $this->connections->defaultFor($user);
    }

    public function adapterFor(AiConnection $connection): ProviderAdapter
    {
        return $this->factory->for($connection);
    }
}
