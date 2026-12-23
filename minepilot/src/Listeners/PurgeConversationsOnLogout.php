<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Listeners;

use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use MinePilot\Attachments\AttachmentService;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Support\CacheKeys;
use Throwable;

/**
 * Plan rule 9.9 and R7: logging out deletes every conversation of the user, and their attachments. Running
 * jobs stop by themselves, because a deleted conversation is the cancel signal. Registered with
 * Event::listen(Logout::class, PurgeConversationsOnLogout::class). Never touches another user's data.
 */
final class PurgeConversationsOnLogout
{
    public function __construct(
        private readonly ConversationStore $store,
        private readonly AttachmentService $attachments,
    ) {
    }

    public function handle(Logout $event): void
    {
        if ($event->user === null) {
            return;
        }

        $userId = (int) $event->user->getAuthIdentifier();

        // The conversations first: that is the part the security rule is about. A held lock (a running job) must
        // never break the logout, so on any failure the cache keys are dropped without the lock; a late job then
        // finds no conversation and stops (decision 47).
        try {
            $this->store->deleteAllForUser($userId);
        } catch (Throwable $error) {
            $this->logFailure('conversation purge', $userId, $error);
            $this->forceForget($userId);
        }

        // Attachments: the whole directory of the user, independent of the cache index.
        try {
            $this->attachments->deleteForUser($userId);
        } catch (Throwable $error) {
            $this->logFailure('attachment purge', $userId, $error);
        }
    }

    /** Last resort when a lock timed out: remove every conversation key of the index and the index itself. */
    private function forceForget(int $userId): void
    {
        /** @var list<int|string> $serverIds */
        $serverIds = Cache::get(CacheKeys::userIndex($userId), []);
        foreach ($serverIds as $serverId) {
            Cache::forget(CacheKeys::conversation($userId, (int) $serverId));
        }
        Cache::forget(CacheKeys::userIndex($userId));
    }

    private function logFailure(string $what, int $userId, Throwable $error): void
    {
        // Ids and the exception class only (rule 4).
        Log::channel((string) config('minepilot.log_channel'))->warning('minepilot logout '.$what.' failed', [
            'user_id' => $userId, 'exception' => $error::class,
        ]);
    }
}
