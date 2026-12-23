<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use Illuminate\Contracts\Cache\LockTimeoutException;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Exceptions\StorageFailed;

/**
 * The only way agent code writes to a conversation: through ConversationStore::updateIfExists() with the ids
 * of the run checked inside the lock. A mismatch or a deleted conversation throws StaleAgentRun and nothing is
 * saved, so a late job can never recreate or change a newer conversation. Never calls the AI or the server.
 */
final class RunGuard
{
    public function __construct(private readonly ConversationStore $store, private readonly StateTrimmer $trimmer = new StateTrimmer())
    {
    }

    /** The stored conversation, or null when it is gone or belongs to another run. Read-only. */
    public function current(RunRef $ref): ?ConversationState
    {
        $state = $this->store->get($ref->userId, $ref->serverId);

        return $state !== null && $ref->matches($state) ? $state : null;
    }

    /**
     * @param  callable(ConversationState): mixed  $change runs under the conversation lock
     *
     * @throws StaleAgentRun|StorageFailed|LockTimeoutException
     */
    public function mutate(RunRef $ref, callable $change): ConversationState
    {
        $trimmer = $this->trimmer;
        $saved = $this->store->updateIfExists(
            $ref->userId,
            $ref->serverId,
            static function (ConversationState $state) use ($ref, $change, $trimmer): void {
                if (! $ref->matches($state)) {
                    throw new StaleAgentRun();
                }
                $change($state);
                $trimmer->trim($state);
            },
        );

        return $saved ?? throw new StaleAgentRun();
    }
}
