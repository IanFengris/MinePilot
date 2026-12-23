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
use MinePilot\Agents\SubagentEvents;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\MessageRole;
use MinePilot\Attachments\AttachmentService;
use MinePilot\Enums\PlanStatus;
use MinePilot\Enums\RunStatus;
use MinePilot\Exceptions\ChatBusy;
use MinePilot\Exceptions\InvalidChatInput;
use MinePilot\Exceptions\NoAiConnection;
use MinePilot\Models\AiConnection;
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
        private readonly SubagentEvents $subagents,
        private readonly AttachmentService $attachments,
    ) {
    }

    /**
     * @param  list<string>  $attachmentIds
     *
     * @throws InvalidChatInput|NoAiConnection|ChatBusy
     */
    public function start(User $user, Server $server, string $text, array $attachmentIds): void
    {
        $attachmentIds = $this->attachments->existing($user->id, $server->id, $attachmentIds);
        $text = $this->validated($text, $attachmentIds);
        $connection = $this->providers->connectionFor($user) ?? throw new NoAiConnection();

        $current = $this->store->getOrCreate($user->id, $server->id);
        $this->assertFree($current); // before superseding anything: a refused message changes nothing
        if ($current->pending !== null || $current->openPlan() !== null) {
            $this->plans->supersedeOpenPlans($user, $server, ConversationRef::of($current));
        }

        $attachmentIds = array_slice(array_values(array_unique($attachmentIds)), 0, (int) config('minepilot.max_attachments_per_message'));
        $message = new StoredMessage(
            (string) Str::uuid(),
            MessageRole::User,
            $this->redactor->redactText($text),
            $this->clock->now(),
            attachmentIds: $attachmentIds,
            attachmentTokens: $this->attachments->estimateTokens($user->id, $server->id, $attachmentIds),
        );

        $this->dispatcher->dispatchFor($this->newRun($user, $server, $message, $connection));
    }

    private function newRun(User $user, Server $server, StoredMessage $message, AiConnection $connection): ConversationState
    {
        return $this->store->update($user->id, $server->id, function (ConversationState $state) use ($message, $connection): void {
            $this->assertFree($state);
            $this->replies->resolve($state, __('minepilot::chat.replies.superseded'));
            $this->subagents->cancelUnfinished($state);
            $state->subagents = []; // transcripts of an older run
            $state->messages[] = $message;
            $state->provider = $connection->provider;
            $state->runStatus = RunStatus::Running;
            $state->cancelRequested = false;
            $state->stepCounter = 0;
            // A new run id ends every job and every approval card of the previous run (decision 7).
            $state->runId = (string) Str::uuid();
        });
    }

    /**
     * No new run while a job may still write: the agent runs, a Stop is being processed, or an approved plan
     * is waiting for or inside its execution (R-3 S4; this also closes the gap right after "Approve").
     *
     * @throws ChatBusy
     */
    private function assertFree(ConversationState $state): void
    {
        if ($state->runStatus->isBusy()) {
            throw new ChatBusy();
        }
        foreach ($state->plans as $plan) {
            if ($plan->status === PlanStatus::Approved || $plan->status === PlanStatus::Executing) {
                throw new ChatBusy();
            }
        }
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
