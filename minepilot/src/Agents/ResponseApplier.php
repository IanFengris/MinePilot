<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Agents;

use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Str;
use MinePilot\Ai\Dto\ChatResponse;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\AgentRole;
use MinePilot\Enums\MessageRole;
use MinePilot\Security\SecretRedactor;
use MinePilot\Support\Clock;

/**
 * Applies one AI answer (flow 8.2 steps 7 and 9): stores the assistant message with its usage, then either
 * runs the tool calls or ends the turn. If the user pressed Stop while the provider was answering, the answer
 * is dropped (its tool calls never run), but its token usage is still counted.
 */
final class ResponseApplier
{
    public function __construct(
        private readonly RunGuard $guard,
        private readonly Transcript $transcript,
        private readonly SecretRedactor $redactor,
        private readonly RunFinisher $finisher,
        private readonly ToolRunner $tools,
        private readonly RunNotifier $notifier,
        private readonly Clock $clock,
    ) {
    }

    /** @throws StaleAgentRun */
    public function apply(RunRef $ref, User $user, Server $server, AgentRole $role, ChatResponse $response): StepOutcome
    {
        $message = new StoredMessage(
            (string) Str::uuid(),
            MessageRole::Assistant,
            $this->redactor->redactText($response->text),
            $this->clock->now(),
            $response->toolCalls,
            null,
            $ref->agentId,
            $response->usage,
            [],
            $response->citations,
        );

        $stopped = false;
        $this->guard->mutate($ref, function (ConversationState $state) use ($ref, $response, $message, &$stopped): void {
            $state->addUsage($ref->agentId, $response->usage);
            if ($state->cancelRequested) {
                $stopped = true;

                return;
            }
            if ($message->text !== '' || $message->toolCalls !== []) {
                $this->transcript->append($state, $message);
            }
        });

        if ($stopped) {
            $this->finisher->stopped($ref);

            return StepOutcome::Stopped;
        }

        return $response->hasToolCalls()
            ? $this->tools->runAll($ref, $user, $server, $role, $response->toolCalls)
            : $this->finish($ref, $user);
    }

    private function finish(RunRef $ref, User $user): StepOutcome
    {
        $state = $this->finisher->idle($ref);
        if ($ref->isMain()) {
            $this->notifier->finished($user, $state);
        }

        return StepOutcome::Done;
    }
}
