<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Support;

/**
 * The only place cache and lock keys are built (plan section 2.3).
 * Pure string builders; holds no state.
 */
final class CacheKeys
{
    private const PREFIX = 'minepilot';

    private function __construct()
    {
    }

    public static function conversation(int $userId, int $serverId): string
    {
        return self::PREFIX.':conversation:'.$userId.':'.$serverId;
    }

    /** Lock guarding read-modify-write of one conversation. */
    public static function conversationLock(int $userId, int $serverId): string
    {
        return self::conversation($userId, $serverId).':lock';
    }

    /** Cache entry listing the server ids a user has conversations for (used by logout purge). */
    public static function userIndex(int $userId): string
    {
        return self::PREFIX.':user_index:'.$userId;
    }

    public static function userIndexLock(int $userId): string
    {
        return self::userIndex($userId).':lock';
    }

    /** Pending OAuth sign-in data (PKCE verifier, state, nonce). */
    public static function oauthPending(int $userId): string
    {
        return self::PREFIX.':oauth_pending:'.$userId;
    }

    /** Lock so parallel jobs never refresh the same rotating refresh token twice. */
    public static function tokenRefresh(int $connectionId): string
    {
        return self::PREFIX.':token_refresh:'.$connectionId;
    }

    /** Only one plan writes to a server at a time. */
    public static function serverWriteLock(int $serverId): string
    {
        return self::PREFIX.':server_write:'.$serverId;
    }

    /** Cached model list of one AI connection. */
    public static function models(int $userId, string $provider): string
    {
        return self::PREFIX.':models:'.$userId.':'.$provider;
    }

    /** Cached Minecraft detection result for one server. */
    public static function detection(int $serverId): string
    {
        return self::PREFIX.':detection:'.$serverId;
    }

    /** Lock serialising the agent loop of one conversation. */
    public static function runLock(int $userId, int $serverId): string
    {
        return self::PREFIX.':run:'.$userId.':'.$serverId;
    }
}
