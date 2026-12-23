<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation;

use MinePilot\Enums\RunStatus;

/**
 * Read-only answer to "what is this user's run doing on this server": one cache read through
 * ConversationStore::get(). Never creates or changes a conversation. Callers must already have
 * verified that the user may use the AI on the server (plan rule 9.3).
 */
final class StatusReader
{
    public function __construct(private readonly ConversationStore $store)
    {
    }

    /** Idle when no conversation exists. A cancelling run still counts as running (a job may still write). */
    public function statusFor(int $userId, int $serverId): RunStatus
    {
        $status = $this->store->get($userId, $serverId)?->runStatus ?? RunStatus::Idle;

        return $status === RunStatus::Cancelling ? RunStatus::Running : $status;
    }
}
