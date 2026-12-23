<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools;

use App\Models\Server;
use App\Models\User;
use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\AgentRole;

/** Who is calling a tool, on which server, with which conversation state. */
final readonly class ToolContext
{
    public function __construct(
        public User $user,
        public Server $server,
        public ConversationState $state,
        public string $agentId,
        public AgentRole $role,
    ) {
    }
}
