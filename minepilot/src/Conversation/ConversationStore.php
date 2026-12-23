<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use MinePilot\Exceptions\StorageFailed;
use MinePilot\Support\CacheKeys;
use MinePilot\Support\Clock;

/**
 * Keeps conversations in the Laravel cache, encrypted with the panel's APP_KEY, with one lock per conversation.
 * SECURITY: all writes go through update(); never get(), modify and put().
 */
final class ConversationStore
{
    /** Seconds the per-conversation lock is held and waited for. */
    private const LOCK_SECONDS = 10;

    public function __construct(private readonly Clock $clock)
    {
    }

    public function get(int $userId, int $serverId): ?ConversationState
    {
        $stored = Cache::get(CacheKeys::conversation($userId, $serverId));
        if (! is_string($stored)) {
            return null;
        }

        try {
            /** @var array<string, mixed> $data */
            $data = Crypt::decrypt($stored);
        } catch (DecryptException) {
            return null; // the panel's APP_KEY was replaced: the chat is unreadable and starts again
        }

        return ConversationState::fromArray($data);
    }

    public function getOrCreate(int $userId, int $serverId): ConversationState
    {
        return $this->get($userId, $serverId)
            ?? $this->update($userId, $serverId, static function (): void {
            });
    }

    /**
     * Re-reads the state under a lock, applies the mutator, bumps the version, saves and refreshes the TTL.
     * Creates an empty conversation if none exists. The mutator mutates the object it receives.
     *
     * @param  callable(ConversationState): mixed  $mutator
     */
    public function update(int $userId, int $serverId, callable $mutator): ConversationState
    {
        $lock = Cache::lock(CacheKeys::conversationLock($userId, $serverId), self::LOCK_SECONDS);

        return $lock->block(self::LOCK_SECONDS, function () use ($userId, $serverId, $mutator): ConversationState {
            $state = $this->get($userId, $serverId) ?? ConversationState::create($userId, $serverId, $this->clock->now());

            return $this->apply($userId, $serverId, $state, $mutator);
        });
    }

    /**
     * Like update(), but NEVER creates a conversation: returns null when none exists. For late writers
     * (queued jobs) that must not resurrect a conversation the user deleted. A mutator that throws aborts
     * the update before anything is saved.
     *
     * @param  callable(ConversationState): mixed  $mutator
     */
    public function updateIfExists(int $userId, int $serverId, callable $mutator): ?ConversationState
    {
        $lock = Cache::lock(CacheKeys::conversationLock($userId, $serverId), self::LOCK_SECONDS);

        return $lock->block(self::LOCK_SECONDS, function () use ($userId, $serverId, $mutator): ?ConversationState {
            $state = $this->get($userId, $serverId);

            return $state === null ? null : $this->apply($userId, $serverId, $state, $mutator);
        });
    }

    /** Runs the mutator on the state read under the lock, bumps the version and saves. */
    private function apply(int $userId, int $serverId, ConversationState $state, callable $mutator): ConversationState
    {
        $mutator($state);

        $state->version++;
        $state->updatedAt = $this->clock->now();

        // Index first: a conversation that is missing there would survive the logout purge.
        $this->addToIndex($userId, $serverId);
        if (! Cache::put(CacheKeys::conversation($userId, $serverId), Crypt::encrypt($state->toArray()), $this->ttl())) {
            throw new StorageFailed();
        }

        return $state;
    }

    public function delete(int $userId, int $serverId): void
    {
        // Jobs treat a missing conversation as "stopped", so removing the key is also the cancel signal.
        Cache::lock(CacheKeys::conversationLock($userId, $serverId), self::LOCK_SECONDS)
            ->block(self::LOCK_SECONDS, function () use ($userId, $serverId): void {
                Cache::forget(CacheKeys::conversation($userId, $serverId));
                $this->removeFromIndex($userId, $serverId);
            });
    }

    public function deleteAllForUser(int $userId): void
    {
        foreach ($this->index($userId) as $serverId) {
            $this->delete($userId, $serverId);
        }

        Cache::forget(CacheKeys::userIndex($userId));
    }

    private function ttl(): \DateTimeInterface
    {
        return $this->clock->now()->addMinutes((int) config('minepilot.conversation_ttl_minutes', 1440));
    }

    /** @return list<int> */
    private function index(int $userId): array
    {
        /** @var list<int> $ids */
        $ids = Cache::get(CacheKeys::userIndex($userId), []);

        return array_values(array_map('intval', $ids));
    }

    private function addToIndex(int $userId, int $serverId): void
    {
        $this->withIndexLock($userId, function () use ($userId, $serverId): void {
            $ids = $this->index($userId);
            if (! in_array($serverId, $ids, true)) {
                $ids[] = $serverId;
            }
            // The database cache also answers false when nothing changed, so the stored list decides.
            if (! Cache::put(CacheKeys::userIndex($userId), $ids, $this->ttl()) && $this->index($userId) !== $ids) {
                throw new StorageFailed();
            }
        });
    }

    private function removeFromIndex(int $userId, int $serverId): void
    {
        $this->withIndexLock($userId, function () use ($userId, $serverId): void {
            $ids = array_values(array_filter(
                $this->index($userId),
                static fn (int $id): bool => $id !== $serverId,
            ));
            Cache::put(CacheKeys::userIndex($userId), $ids, $this->ttl());
        });
    }

    private function withIndexLock(int $userId, callable $callback): void
    {
        Cache::lock(CacheKeys::userIndexLock($userId), self::LOCK_SECONDS)
            ->block(self::LOCK_SECONDS, $callback);
    }
}
