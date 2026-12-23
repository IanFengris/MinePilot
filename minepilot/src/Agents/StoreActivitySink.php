<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Log;
use MinePilot\Conversation\ActivityEvent;
use MinePilot\Conversation\ConversationState;
use MinePilot\Exceptions\StorageFailed;
use MinePilot\Tools\Contracts\ActivitySink;
use MinePilot\Tools\ToolContext;

/**
 * Production ActivitySink: saves the finished event of a tool call into the conversation through RunGuard.
 * An event of a stale run is dropped, never written into a newer conversation. Never fails the tool call.
 */
final class StoreActivitySink implements ActivitySink
{
    public function __construct(private readonly RunGuard $guard)
    {
    }

    public function record(ToolContext $context, ActivityEvent $event): void
    {
        $ref = new RunRef($context->user->id, $context->server->id, $context->state->id, $context->state->runId, $context->agentId);

        try {
            $this->guard->mutate($ref, static function (ConversationState $state) use ($event): void {
                $state->activity[] = $event;
            });
        } catch (StaleAgentRun) {
            // The conversation was stopped or replaced meanwhile; the event belongs to nobody any more.
        } catch (StorageFailed|LockTimeoutException $error) {
            // Losing one activity line must not discard the tool's result and the jobs it still has to queue.
            Log::channel((string) config('minepilot.log_channel'))->warning('minepilot tool activity not recorded', [
                'conversation_id' => $ref->conversationId, 'exception' => $error::class,
            ]);
        }
    }
}
