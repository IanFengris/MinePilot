<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Chat;

use App\Models\Server;
use App\Models\User;
use MinePilot\Agents\AgentStepDispatcher;
use MinePilot\Agents\ForcedStop;
use MinePilot\Agents\ModelResolver;
use MinePilot\Agents\ProviderSource;
use MinePilot\Ai\ModelCatalog;
use MinePilot\Attachments\AttachmentService;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\PendingType;
use MinePilot\Enums\RunStatus;
use MinePilot\Exceptions\InvalidChatInput;
use MinePilot\Exceptions\NoAiConnection;
use MinePilot\Plans\ConversationRef;
use MinePilot\Plans\PlanService;

/**
 * The header buttons of the chat: mode, model, Stop, and New conversation (flows 8.6 and 8.9).
 * Stop only sets flags (or closes a waiting question); a running job ends itself at its next check. A second
 * Stop while the run is still cancelling closes it by force, for the case that no job is left to do it.
 */
final class ConversationControls
{
    public function __construct(
        private readonly ConversationStore $store,
        private readonly PlanService $plans,
        private readonly PendingReplies $replies,
        private readonly AgentStepDispatcher $dispatcher,
        private readonly ProviderSource $providers,
        private readonly ModelCatalog $catalog,
        private readonly AttachmentService $attachments,
        private readonly ForcedStop $forcedStop,
    ) {
    }

    /** Switching to Ask cancels every open plan (R16). The same toggle answers a matching open question. */
    public function setMode(User $user, Server $server, ChatMode $mode): void
    {
        $current = $this->store->getOrCreate($user->id, $server->id);
        if ($mode === ChatMode::Ask) {
            $this->plans->cancelOpenPlans($user, $server, ConversationRef::of($current));
        }

        $resumed = false;
        $state = $this->store->updateIfExists($user->id, $server->id, function (ConversationState $state) use ($mode, &$resumed): void {
            $state->mode = $mode;
            $reply = match ($state->pending?->type) {
                PendingType::Plan => $mode === ChatMode::Ask ? __('minepilot::chat.replies.plan_cancelled') : null,
                PendingType::ModeSwitch => $mode === ChatMode::Agent ? __('minepilot::chat.replies.mode_switched') : null,
                default => null,
            };
            if ($reply !== null) {
                $this->replies->resolve($state, $reply);
                $state->runStatus = RunStatus::Running;
                $resumed = true;
            }
        });

        if ($resumed && $state !== null) {
            $this->dispatcher->dispatchFor($state);
        }
    }

    /** @throws InvalidChatInput|NoAiConnection */
    public function setModel(User $user, Server $server, string $selection): void
    {
        if ($selection !== ModelResolver::AUTO) {
            $connection = $this->providers->connectionFor($user) ?? throw new NoAiConnection();
            if (! $this->catalog->offers($connection, $selection)) {
                throw new InvalidChatInput(InvalidChatInput::UNKNOWN_MODEL);
            }
        }

        $this->store->update($user->id, $server->id, static function (ConversationState $state) use ($selection): void {
            $state->modelSelection = $selection;
        });
    }

    public function stop(User $user, Server $server): void
    {
        $current = $this->store->get($user->id, $server->id);
        if ($current === null) {
            return;
        }
        if ($current->runStatus === RunStatus::WaitingForUser) {
            $this->plans->cancelOpenPlans($user, $server, ConversationRef::of($current));
        }

        $this->store->updateIfExists($user->id, $server->id, function (ConversationState $state): void {
            if ($state->runStatus === RunStatus::Cancelling) {
                // Second Stop: the job that should close the run may be gone (killed worker, R-4 S4).
                $this->replies->resolve($state, __('minepilot::chat.replies.stopped'));
                $this->forcedStop->close($state);
            } elseif ($state->runStatus === RunStatus::Running || $state->runStatus === RunStatus::Executing) {
                $state->cancelRequested = true;
                $state->runStatus = RunStatus::Cancelling;
            } elseif ($state->runStatus === RunStatus::WaitingForUser) {
                $this->replies->resolve($state, __('minepilot::chat.replies.stopped'));
                $state->runStatus = RunStatus::Idle;
            }
        });
    }

    /** Deleting the conversation is the cancel signal for every running job; the new one starts in Ask mode. */
    public function newConversation(User $user, Server $server): ConversationState
    {
        $this->store->delete($user->id, $server->id);
        $this->attachments->deleteForConversation($user->id, $server->id);

        return $this->store->getOrCreate($user->id, $server->id);
    }

}
