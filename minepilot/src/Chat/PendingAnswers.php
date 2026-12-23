<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Chat;

use App\Models\Server;
use App\Models\User;
use MinePilot\Access\AccessGuard;
use MinePilot\Agents\AgentStepDispatcher;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Conversation\PendingInteraction;
use MinePilot\Conversation\ReadGrant;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\PendingType;
use MinePilot\Enums\RunStatus;
use MinePilot\Exceptions\StalePendingAnswer;
use MinePilot\Plans\ConversationRef;
use MinePilot\Support\Clock;

/**
 * The user's answers to a read request and a mode-switch offer. SECURITY: these are the ONLY places that add a
 * read grant or accept a mode switch, and they run only from a click (plan rule 7). Each answer is bound to the
 * conversation id, run id and pending id of the card, so a double click or a stale card changes nothing.
 */
final class PendingAnswers
{
    public function __construct(
        private readonly ConversationStore $store,
        private readonly AccessGuard $access,
        private readonly PendingReplies $replies,
        private readonly AgentStepDispatcher $dispatcher,
        private readonly Clock $clock,
    ) {
    }

    /** @throws StalePendingAnswer */
    public function answerReadRequest(User $user, Server $server, ConversationRef $ref, string $pendingId, bool $allow): void
    {
        // Permission checks may hit the database (detection), so they run BEFORE the conversation lock.
        $checked = $allow ? $this->readablePaths($user, $server, $pendingId) : [];

        $this->answer($user, $server, $ref, $pendingId, PendingType::ReadRequest, function (ConversationState $state, PendingInteraction $pending) use ($checked): void {
            // Only paths that are both allowed now and on the card that is being answered.
            $paths = array_values(array_intersect($checked, $this->cardPaths($pending)));

            // The tool's own text never reached the AI: this answer takes its place.
            $dropped = array_filter((array) ($pending->payload['dropped'] ?? []), 'is_string');
            $note = $dropped === [] ? '' : "\n".__('minepilot::tools.request_read_access.dropped', ['paths' => implode(', ', $dropped)]);

            if ($paths === []) {
                $this->replies->resolve($state, __('minepilot::chat.replies.read_denied').$note);

                return;
            }
            $state->readGrants[] = new ReadGrant($paths, $this->clock->now());
            $this->replies->resolve($state, __('minepilot::chat.replies.read_allowed', ['paths' => implode(', ', $paths)]).$note);
        });
    }

    /** @throws StalePendingAnswer */
    public function answerModeSwitch(User $user, Server $server, ConversationRef $ref, string $pendingId, bool $accept): void
    {
        $this->answer($user, $server, $ref, $pendingId, PendingType::ModeSwitch, function (ConversationState $state) use ($accept): void {
            if ($accept) {
                $state->mode = ChatMode::Agent;
            }
            $this->replies->resolve($state, __($accept ? 'minepilot::chat.replies.mode_accepted' : 'minepilot::chat.replies.mode_declined'));
        });
    }

    /** @param callable(ConversationState, PendingInteraction): void $apply */
    private function answer(User $user, Server $server, ConversationRef $ref, string $pendingId, PendingType $type, callable $apply): void
    {
        $state = $this->store->updateIfExists($user->id, $server->id, function (ConversationState $state) use ($ref, $pendingId, $type, $apply): void {
            $pending = $state->pending;
            if (! $ref->matches($state) || $pending === null || $pending->id !== $pendingId || $pending->type !== $type) {
                throw new StalePendingAnswer();
            }
            $apply($state, $pending);
            $state->runStatus = RunStatus::Running;
        });

        $this->dispatcher->dispatchFor($state ?? throw new StalePendingAnswer());
    }

    /**
     * Paths from the card that the user may still read (rights can change while a card is open).
     *
     * @return list<string>
     */
    private function readablePaths(User $user, Server $server, string $pendingId): array
    {
        $pending = $this->store->get($user->id, $server->id)?->pending;
        if ($pending === null || $pending->id !== $pendingId) {
            return [];
        }

        return array_values(array_filter(
            $this->cardPaths($pending),
            fn (string $path): bool => $this->access->canRead($user, $server, $path),
        ));
    }

    /** @return list<string> */
    private function cardPaths(PendingInteraction $pending): array
    {
        return array_values(array_filter((array) ($pending->payload['paths'] ?? []), 'is_string'));
    }
}
