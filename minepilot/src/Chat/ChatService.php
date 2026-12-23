<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Chat;

use App\Models\Server;
use App\Models\User;
use MinePilot\Access\AccessGuard;
use MinePilot\Attachments\Dto\Attachment;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Enums\ChatMode;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Plans\ConversationRef;

/**
 * The ONLY entry point of the UI (plan 2.1). Every method first asks AccessGuard::assertCanUse and then hands
 * over to a small class of this folder. Cards (read request, plan, mode switch) pass the ConversationRef they
 * were rendered with, so an old tab can never answer for a newer conversation. It holds no state and never
 * calls the AI or the server itself.
 */
final class ChatService
{
    public function __construct(
        private readonly AccessGuard $access,
        private readonly ConversationStore $store,
        private readonly TurnStarter $turns,
        private readonly PendingAnswers $answers,
        private readonly PlanApprovals $approvals,
        private readonly ConversationControls $controls,
        private readonly AttachmentActions $attachments,
        private readonly ManualCompaction $compaction,
        private readonly ExclusionActions $exclusions,
    ) {
    }

    /** The current conversation (created empty, in Ask mode, when there is none). Read it in render(). */
    public function conversation(User $user, Server $server): ConversationState
    {
        $this->access->assertCanUse($user, $server);

        return $this->store->getOrCreate($user->id, $server->id);
    }

    /**
     * @param  list<string>  $attachmentIds ids returned by the attachment upload
     *
     * @throws MinePilotException
     */
    public function sendMessage(User $user, Server $server, string $text, array $attachmentIds = []): void
    {
        $this->access->assertCanUse($user, $server);
        $this->turns->start($user, $server, $text, $attachmentIds);
    }

    public function answerReadRequest(User $user, Server $server, ConversationRef $ref, string $pendingId, bool $allow): void
    {
        $this->access->assertCanUse($user, $server);
        $this->answers->answerReadRequest($user, $server, $ref, $pendingId, $allow);
    }

    public function answerModeSwitch(User $user, Server $server, ConversationRef $ref, string $pendingId, bool $accept): void
    {
        $this->access->assertCanUse($user, $server);
        $this->answers->answerModeSwitch($user, $server, $ref, $pendingId, $accept);
    }

    /** @param string $hash the plan hash shown on the card */
    public function approvePlan(User $user, Server $server, ConversationRef $ref, string $planId, string $hash): void
    {
        $this->access->assertCanUse($user, $server);
        $this->approvals->approve($user, $server, $ref, $planId, $hash);
    }

    public function rejectPlan(User $user, Server $server, ConversationRef $ref, string $planId): void
    {
        $this->access->assertCanUse($user, $server);
        $this->approvals->reject($user, $server, $ref, $planId);
    }

    public function setMode(User $user, Server $server, ChatMode $mode): void
    {
        $this->access->assertCanUse($user, $server);
        $this->controls->setMode($user, $server, $mode);
    }

    /** @param string $selection "auto" or a model id of the user's default connection */
    public function setModel(User $user, Server $server, string $selection): void
    {
        $this->access->assertCanUse($user, $server);
        $this->controls->setModel($user, $server, $selection);
    }

    public function stop(User $user, Server $server): void
    {
        $this->access->assertCanUse($user, $server);
        $this->controls->stop($user, $server);
    }

    public function newConversation(User $user, Server $server): ConversationState
    {
        $this->access->assertCanUse($user, $server);

        return $this->controls->newConversation($user, $server);
    }

    /** Runs in this request, so the caller can say what happened. */
    public function compactNow(User $user, Server $server): CompactionOutcome
    {
        $this->access->assertCanUse($user, $server);

        return $this->compaction->run($user, $server);
    }

    /** A path or glob the AI must not touch. The stored list is ConversationState::$exclusions. */
    public function addExclusion(User $user, Server $server, ConversationRef $ref, string $exclusion): void
    {
        $this->access->assertCanUse($user, $server);
        $this->exclusions->add($user, $server, $ref, $exclusion);
    }

    public function removeExclusion(User $user, Server $server, ConversationRef $ref, string $exclusion): void
    {
        $this->access->assertCanUse($user, $server);
        $this->exclusions->remove($user, $server, $ref, $exclusion);
    }

    public function clearExclusions(User $user, Server $server, ConversationRef $ref): void
    {
        $this->access->assertCanUse($user, $server);
        $this->exclusions->clear($user, $server, $ref);
    }

    /** Takes back an attachment that was not sent: file, quota and the read grant of a server-file pick. */
    public function removeAttachment(User $user, Server $server, string $attachmentId): void
    {
        $this->access->assertCanUse($user, $server);
        $this->attachments->remove($user, $server, $attachmentId);
    }

    /** "Pick from server files": needs file_read; the pick counts as a read grant for that file. */
    public function attachServerFile(User $user, Server $server, string $path): Attachment
    {
        $this->access->assertCanUse($user, $server);

        return $this->attachments->attachServerFile($user, $server, $path);
    }

    /**
     * "Preview shared data": what the attachments of the next request contain, as it will be sent.
     *
     * @param  list<string>  $attachmentIds  attached but not sent yet
     * @return list<array{name: string, kind: string, text?: string, note?: string}>
     */
    public function previewSharedData(User $user, Server $server, array $attachmentIds = []): array
    {
        $this->access->assertCanUse($user, $server);

        return $this->attachments->preview($user, $server, $attachmentIds);
    }
}
