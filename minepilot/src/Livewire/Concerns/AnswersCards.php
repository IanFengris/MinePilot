<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Livewire\Concerns;

use App\Models\Server;
use App\Models\User;
use MinePilot\Plans\ConversationRef;

/**
 * The buttons of the inline cards. Each call carries the conversation id, run id and pending or plan id
 * the card was rendered with; the services reject anything that is out of date.
 */
trait AnswersCards
{
    public function answerRead(string $pendingId, bool $allow, string $conversationId, string $runId): void
    {
        $ref = new ConversationRef($conversationId, $runId);
        $this->guard(fn (User $u, Server $s) => $this->chat->answerReadRequest($u, $s, $ref, $pendingId, $allow));
    }

    public function answerModeSwitch(string $pendingId, bool $accept, string $conversationId, string $runId): void
    {
        $ref = new ConversationRef($conversationId, $runId);
        $this->guard(fn (User $u, Server $s) => $this->chat->answerModeSwitch($u, $s, $ref, $pendingId, $accept));
    }

    public function approvePlan(string $planId, string $hash, string $conversationId, string $runId): void
    {
        $ref = new ConversationRef($conversationId, $runId);
        $this->guard(fn (User $u, Server $s) => $this->chat->approvePlan($u, $s, $ref, $planId, $hash));
    }

    public function rejectPlan(string $planId, string $conversationId, string $runId): void
    {
        $ref = new ConversationRef($conversationId, $runId);
        $this->guard(fn (User $u, Server $s) => $this->chat->rejectPlan($u, $s, $ref, $planId));
    }
}
