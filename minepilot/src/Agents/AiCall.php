<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use MinePilot\Ai\Contracts\ProviderAdapter;
use MinePilot\Ai\Dto\ChatRequest;
use MinePilot\Ai\Dto\ChatResponse;
use MinePilot\Conversation\ActivityEvent;
use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;
use MinePilot\Exceptions\ProviderError;
use Throwable;

/**
 * Makes ONE provider call and records it in the activity timeline (running, then completed or failed with
 * the token usage). The call itself runs outside any lock. Never retries: a provider error is final (flow 8.2.10).
 */
final class AiCall
{
    public function __construct(private readonly RunGuard $guard, private readonly ActivityEvents $events)
    {
    }

    /**
     * @throws ProviderError the same error after the failed event was recorded
     * @throws StaleAgentRun when the run is no longer current
     */
    public function call(RunRef $ref, ProviderAdapter $adapter, ChatRequest $request): ChatResponse
    {
        $event = $this->events->started(
            $ref,
            ActivityType::AiCall,
            __('minepilot::chat.activity.ai_call', ['model' => $request->model]),
            __('minepilot::chat.activity.ai_call_input', ['messages' => count($request->messages), 'tools' => count($request->tools)]),
        );
        $this->guard->mutate($ref, static function (ConversationState $state) use ($event): void {
            $state->activity[] = $event;
        });

        try {
            $response = $adapter->chat($request);
        } catch (Throwable $error) {
            $output = $error instanceof ProviderError ? $error->userMessage() : null;
            $this->close($ref, $this->events->finished($event, ActivityStatus::Failed, $output));

            throw $error;
        }

        $this->close($ref, $this->events->finished($event, ActivityStatus::Completed, $response->text, $response->usage));

        return $response;
    }

    private function close(RunRef $ref, ActivityEvent $finished): void
    {
        $this->guard->mutate($ref, fn (ConversationState $state) => $this->events->replace($state, $finished));
    }
}
