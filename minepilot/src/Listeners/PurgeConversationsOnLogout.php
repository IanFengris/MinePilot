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
        /** @var list<int|string> $serverIds */
        $serverIds = Cache::get(CacheKeys::userIndex($userId), []);

        // The conversations first: that is the part the security rule is about.
        $this->store->deleteAllForUser($userId);

        foreach ($serverIds as $serverId) {
            try {
                $this->attachments->deleteForConversation($userId, (int) $serverId);
            } catch (Throwable $error) {
                Log::channel((string) config('minepilot.log_channel'))->warning('minepilot attachment purge failed', [
                    'user_id' => $userId, 'server_id' => (int) $serverId, 'exception' => $error::class,
                ]);
            }
        }
    }
}
