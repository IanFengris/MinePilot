<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Jobs;

use Illuminate\Support\Facades\Cache;
use MinePilot\Support\CacheKeys;
use Throwable;

/**
 * A job that may run longer than the queue's retry_after is re-delivered while it still works, and the worker
 * then calls its failed() hook (R-3 B2). A running job therefore writes a heartbeat; failed() ignores the call
 * while the heartbeat is fresh. A real worker timeout (TimeoutExceededException) means the job is dead, so that
 * one is never ignored. Holds no state of its own; the heartbeat lives in the cache.
 */
final class JobHeartbeat
{
    /** Takes the heartbeat once: false when a copy of this job is already running (duplicate delivery). */
    public function claim(string $conversationId, string $jobId): bool
    {
        return Cache::add(CacheKeys::jobHeartbeat($conversationId, $jobId), time(), $this->ttl());
    }

    /** @param int|null $ttl lifetime in seconds for a job that beats only once; default is the agent step TTL */
    public function beat(string $conversationId, string $jobId, ?int $ttl = null): void
    {
        Cache::put(CacheKeys::jobHeartbeat($conversationId, $jobId), time(), $ttl ?? $this->ttl());
    }

    public function clear(string $conversationId, string $jobId): void
    {
        Cache::forget(CacheKeys::jobHeartbeat($conversationId, $jobId));
    }

    public function isFresh(string $conversationId, string $jobId): bool
    {
        return Cache::has(CacheKeys::jobHeartbeat($conversationId, $jobId));
    }

    /** True when failed() must do nothing because the job is still running. */
    public function stillRunning(Throwable $exception, string $conversationId, string $jobId): bool
    {
        return ! $exception instanceof \Illuminate\Queue\TimeoutExceededException && $this->isFresh($conversationId, $jobId);
    }

    private function ttl(): int
    {
        return max((int) config('minepilot.job_heartbeat_ttl_seconds'), JobTimeouts::agentStep());
    }
}
