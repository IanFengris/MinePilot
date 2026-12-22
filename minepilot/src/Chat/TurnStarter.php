<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Chat;

use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Str;
use MinePilot\Agents\AgentStepDispatcher;
use MinePilot\Agents\ProviderSource;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\RunStatus;
use MinePilot\Exceptions\ChatBusy;
use MinePilot\Exceptions\InvalidChatInput;
use MinePilot\Exceptions\NoAiConnection;
use MinePilot\Plans\ConversationRef;
use MinePilot\Plans\PlanService;
use MinePilot\Security\SecretRedactor;
use MinePilot\Support\Clock;

/**
 * Flow 8.1: appends the user's message, starts a NEW run (new run id, step counter 0) and queues the first
 * agent step, then returns at once. A question or plan that was still open is closed first: the plan becomes
 * "superseded" and the AI's tool call gets a "user sent a new message" result. Never calls the AI itself.
 */
final class TurnStarter
{
    public function __construct(
        private readonly ConversationStore $store,
        private readonly ProviderSource $providers,
        private readonly PlanService $plans,
        private readonly PendingReplies $replies,
        private readonly AgentStepDispatcher $dispatcher,
        private readonly SecretRedactor $redactor,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @param  list<string>  $attachmentIds
     *
     * @throws InvalidChatInput|NoAiConnection|ChatBusy
     */
    public function start(User $user, Server $server, string $text, array $attachmentIds): void
    {
        $text = $this->validated($text, $attachmentIds);
        $connection = $this->providers->connectionFor($user) ?? throw new NoAiConnection();

        $current = $this->store->getOrCreate($user->id, $server->id);
        if ($current->pending !== null || $current->openPlan() !== null) {
            $this->plans->supersedeOpenPlans($user, $server, ConversationRef::of($current));
        }

        $message = new StoredMessage(
            (string) Str::uuid(),
            MessageRole::User,
            $this->redactor->redactText($text),
            $this->clock->now(),
            attachmentIds: array_slice(array_values(array_unique($attachmentIds)), 0, (int) config('minepilot.max_attachments_per_message')),
        );

        $state = $this->store->update($user->id, $server->id, function (ConversationState $state) use ($message, $connection): void {
            if ($state->runStatus === RunStatus::Running || $state->runStatus === RunStatus::Executing) {
                throw new ChatBusy();
            }
            $this->replies->resolve($state, __('minepilot::chat.replies.superseded'));
            $state->messages[] = $message;
            $state->provider = $connection->provider;
            $state->runStatus = RunStatus::Running;
            $state->cancelRequested = false;
            $state->stepCounter = 0;
            // A new run id ends every job and every approval card of the previous run (decision 7).
            $state->runId = (string) Str::uuid();
        });

        $this->dispatcher->dispatchFor($state);
    }

    /** @param list<string> $attachmentIds */
    private function validated(string $text, array $attachmentIds): string
    {
        $text = trim($text);
        if ($text === '' && $attachmentIds === []) {
            throw new InvalidChatInput(InvalidChatInput::EMPTY_MESSAGE);
        }
        if (mb_strlen($text) > (int) config('minepilot.chat_message_max_chars')) {
            throw new InvalidChatInput(InvalidChatInput::MESSAGE_TOO_LONG);
        }

        return $text;
    }
}
