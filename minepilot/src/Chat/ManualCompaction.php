<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Chat;

use App\Models\Server;
use App\Models\User;
use MinePilot\Conversation\Compactor;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Exceptions\ChatBusy;

/**
 * "Compact now" (flow 8.8), run inside the user's request so the result can be shown at once. It never changes
 * the run status and refuses while a run is active.
 */
final class ManualCompaction
{
    public function __construct(private readonly ConversationStore $store, private readonly Compactor $compactor)
    {
    }

    /** @throws \MinePilot\Exceptions\MinePilotException */
    public function run(User $user, Server $server): CompactionOutcome
    {
        $state = $this->store->getOrCreate($user->id, $server->id);
        if ($state->runStatus->isBusy()) {
            throw new ChatBusy();
        }
        if (count($state->messages) - Compactor::KEEP_RECENT_MESSAGES <= $state->summarizedUntil) {
            return CompactionOutcome::NothingToDo;
        }

        // The AI call may outlast the web server's default limit; 0 means there is none (CLI).
        if ((int) ini_get('max_execution_time') > 0) {
            set_time_limit((int) config('minepilot.compaction_job_timeout_seconds'));
        }

        return $this->compactor->compact($user->id, $server->id, $state->id, $state->runId)
            ? CompactionOutcome::Compacted
            : CompactionOutcome::Failed;
    }
}
