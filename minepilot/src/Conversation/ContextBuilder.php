<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation;

use App\Models\Server;
use App\Models\User;
use MinePilot\Ai\Dto\ModelInfo;
use MinePilot\Conversation\Context\ContextMessages;
use MinePilot\Conversation\Context\SystemPromptBuilder;
use MinePilot\Enums\AgentRole;

/**
 * Builds what the AI sees for one step (plan 8.2 step 3): system prompt (main + mode + software + security
 * rules + structured state + server summary) and the messages (summary + everything after summarizedUntil).
 * Every piece passes SecretRedactor. Read-only: it never changes the conversation or the server.
 */
final class ContextBuilder
{
    public function __construct(
        private readonly SystemPromptBuilder $system,
        private readonly ContextMessages $messages,
    ) {
    }

    /**
     * @param  bool  $preview  "Preview shared data": the same text the AI would get, but images are not loaded
     */
    public function build(
        ConversationState $state,
        Server $server,
        User $user,
        AgentRole $role = AgentRole::Main,
        string $agentId = 'main',
        ?ModelInfo $model = null,
        bool $preview = false,
    ): BuiltContext {
        return new BuiltContext(
            $this->system->build($state, $server, $user, $role),
            $this->messages->build($state, $server, $user, $agentId, $model, $preview),
        );
    }
}
