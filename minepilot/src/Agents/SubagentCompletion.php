<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use MinePilot\Jobs\FinishSubagentsJob;
use MinePilot\Support\CacheKeys;
use Throwable;

/**
 * Replaces Bus::batch (R-3 B1). One lock-guarded cache counter per spawn call (conversation + run + token) holds the
 * number of subagents still working. Each finished subagent decrements it exactly once (a per-agent mark stops a
 * double report); whoever reaches zero queues FinishSubagentsJob. Needs only the cache, no database table.
 */
final class SubagentCompletion
{
    /** Lifetime of the counter lock and the longest wait for it; it only guards three cache calls. */
    private const LOCK_SECONDS = 10;

    public function __construct(private readonly Dispatcher $bus, private readonly SubagentFinisher $finisher)
    {
    }

    public function begin(SubagentRunRef $ref, string $token, int $count): void
    {
        Cache::put(CacheKeys::subagentPending($ref->conversationId, $ref->runId, $token), $count, $this->ttl());
    }

    /** False after forget() or expiry: a subagent job that finds no counter must not run. */
    public function isActive(SubagentRunRef $ref, string $token): bool
    {
        return Cache::has(CacheKeys::subagentPending($ref->conversationId, $ref->runId, $token));
    }

    public function forget(SubagentRunRef $ref, string $token): void
    {
        Cache::forget(CacheKeys::subagentPending($ref->conversationId, $ref->runId, $token));
    }

    /**
     * One subagent ended (success, failure, stop or crash). Safe to call twice for the same agent.
     *
     * @param  list<string>  $agentIds
     */
    public function done(SubagentRunRef $ref, string $token, string $agentId, array $agentIds): void
    {
        if (! Cache::add(CacheKeys::subagentDone($ref->conversationId, $ref->runId, $token, $agentId), 1, $this->ttl())) {
            return;
        }
        try {
            $last = $this->countDown($ref, $token);
        } catch (LockTimeoutException $error) {
            // Not counted: take the mark back, so failed() of this job can report the agent again.
            Cache::forget(CacheKeys::subagentDone($ref->conversationId, $ref->runId, $token, $agentId));

            throw $error;
        }
        if ($last) {
            $this->finish($ref, $token, $agentIds);
        }
    }

    /**
     * True for the report that brought the counter to zero. Locked, because decrement is a plain read and
     * write on Pelican's default file cache and two workers could lose one (R-4 S3).
     *
     * @throws LockTimeoutException
     */
    private function countDown(SubagentRunRef $ref, string $token): bool
    {
        $key = CacheKeys::subagentPending($ref->conversationId, $ref->runId, $token);
        $lock = Cache::lock(CacheKeys::subagentPendingLock($ref->conversationId, $ref->runId, $token), self::LOCK_SECONDS);

        return (bool) $lock->block(self::LOCK_SECONDS, static function () use ($key): bool {
            if (! Cache::has($key) || Cache::decrement($key) > 0) {
                return false;
            }
            Cache::forget($key);

            return true;
        });
    }

    /** @param list<string> $agentIds */
    private function finish(SubagentRunRef $ref, string $token, array $agentIds): void
    {
        try {
            $this->bus->dispatch(new FinishSubagentsJob($ref->userId, $ref->serverId, $ref->conversationId, $ref->runId, $token, $agentIds));
        } catch (Throwable $error) {
            Log::channel((string) config('minepilot.log_channel'))->warning('minepilot finish job not queued', [
                'conversation_id' => $ref->conversationId, 'exception' => $error::class,
            ]);
            // The queue is down: deliver here instead of leaving the conversation waiting for ever.
            $this->finisher->finish($ref, $token, $agentIds);
        }
    }

    private function ttl(): int
    {
        return (int) config('minepilot.conversation_ttl_minutes') * 60;
    }
}
