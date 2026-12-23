<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Attachments;

use MinePilot\Conversation\ConversationStore;
use MinePilot\Support\Clock;

/**
 * Deletes expired attachments (R-3 S6). An attachment expires attachment_ttl_minutes after it was stored,
 * unless a live conversation still has it in a message that is sent to the model. Running it frees the quota.
 */
final class AttachmentPruner
{
    public function __construct(
        private readonly AttachmentStore $store,
        private readonly ConversationStore $conversations,
        private readonly Clock $clock,
    ) {
    }

    /** @return int attachments deleted */
    public function pruneAll(): int
    {
        $cutoff = $this->clock->now()->subMinutes((int) config('minepilot.attachment_ttl_minutes'))->getTimestamp();
        $deleted = 0;

        foreach ($this->store->owners() as [$userId, $serverId]) {
            $deleted += $this->store->pruneOlderThan($userId, $serverId, $cutoff, $this->referencedIds($userId, $serverId));
        }

        return $deleted;
    }

    /** @return list<string> */
    private function referencedIds(int $userId, int $serverId): array
    {
        $state = $this->conversations->get($userId, $serverId);
        if ($state === null) {
            return [];
        }

        $ids = [];
        foreach (array_slice($state->messages, $state->summarizedUntil) as $message) {
            array_push($ids, ...$message->attachmentIds);
        }

        return $ids;
    }
}
