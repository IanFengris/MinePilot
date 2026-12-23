<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Server\Support;

use App\Models\Server;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use MinePilot\Activity\ChangeItem;
use MinePilot\Activity\ChangesList;
use MinePilot\Conversation\ConversationState;
use MinePilot\Models\ChangeRecord;
use MinePilot\Support\CacheKeys;

/**
 * Caches ChangesList for the dashboard: building it reads files from the server, which must not happen on
 * every poll tick. It is rebuilt when a change record appears or changes, and at the latest after a minute
 * (so a revoked read permission takes effect).
 */
final class ConversationChanges
{
    private const CACHE_SECONDS = 60;

    public function __construct(private readonly ChangesList $changes)
    {
    }

    /** @return list<ChangeItem> */
    public function for(ConversationState $state, User $user, Server $server): array
    {
        // Encrypted like the conversation: the diffs hold file contents.
        $rows = Crypt::decrypt(Cache::remember(
            CacheKeys::changesList($user->id, $server->id, $state->id, $this->fingerprint($state, $user, $server)),
            self::CACHE_SECONDS,
            // Plain arrays: cached objects may not be restored (cache.serializable_classes).
            fn (): string => Crypt::encrypt(array_map(static fn (ChangeItem $item): array => [
                $item->id, $item->summary, $item->path, $item->stepLabel, $item->at->toIso8601String(), $item->diff, $item->note,
            ], $this->changes->build($state, $user, $server))),
        ));

        return array_map(static fn (array $r): ChangeItem => new ChangeItem(
            $r[0],
            $r[1],
            $r[2],
            $r[3],
            CarbonImmutable::parse($r[4]),
            $r[5],
            $r[6],
        ), $rows);
    }

    private function fingerprint(ConversationState $state, User $user, Server $server): string
    {
        $query = ChangeRecord::query()
            ->where('conversation_id', $state->id)
            ->where('server_id', $server->id)
            ->where('user_id', $user->id);

        return $query->count().':'.$query->max('updated_at');
    }
}
