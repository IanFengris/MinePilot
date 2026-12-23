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

    /** Cached Minecraft detection result for one server with its current egg. */
    public static function detection(int $serverId, int $eggId): string
    {
        return self::PREFIX.':detection:'.$serverId.':'.$eggId;
    }

    /** Lock serialising the agent loop of one conversation. */
    public static function runLock(int $userId, int $serverId): string
    {
        return self::PREFIX.':run:'.$userId.':'.$serverId;
    }

    /** Remaining unfinished subagents of one spawn_subagents call (a counter; the last one finishes the batch). */
    public static function subagentPending(string $conversationId, string $runId, string $token): string
    {
        return self::PREFIX.':subagent_pending:'.$conversationId.':'.$runId.':'.$token;
    }

    /** Lock around the decrement of that counter (the file cache has no atomic decrement). */
    public static function subagentPendingLock(string $conversationId, string $runId, string $token): string
    {
        return self::subagentPending($conversationId, $runId, $token).':lock';
    }

    /** Set once per finished subagent so a double report (job end plus failed()) never counts twice. */
    public static function subagentDone(string $conversationId, string $runId, string $token, string $agentId): string
    {
        return self::PREFIX.':subagent_done:'.$conversationId.':'.$runId.':'.$token.':'.$agentId;
    }

    /** Proof that a long queue job is still running (refreshed by the job; see JobHeartbeat). */
    public static function jobHeartbeat(string $conversationId, string $jobId): string
    {
        return self::PREFIX.':job_heartbeat:'.$conversationId.':'.$jobId;
    }

    /** Set for a while after a failed automatic compaction, so it is not retried at every step. */
    public static function compactionBackoff(string $conversationId): string
    {
        return self::PREFIX.':compaction_backoff:'.$conversationId;
    }

    /** Cached "changes" list of the activity dashboard (MC-24); the fingerprint changes with the records. */
    public static function changesList(int $userId, int $serverId, string $conversationId, string $fingerprint): string
    {
        return self::PREFIX.':changes:'.$userId.':'.$serverId.':'.$conversationId.':'.sha1($fingerprint);
    }
}
