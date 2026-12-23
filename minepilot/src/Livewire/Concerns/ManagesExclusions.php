<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Livewire\Concerns;

use App\Models\Server;
use App\Models\User;
use MinePilot\Plans\ConversationRef;

/** The small editor of excluded paths. Each call carries the conversation and run id it was rendered with. */
trait ManagesExclusions
{
    public string $exclusionDraft = '';

    public function addExclusion(string $conversationId, string $runId): void
    {
        $ref = new ConversationRef($conversationId, $runId);
        if ($this->guard(fn (User $u, Server $s) => $this->chat->addExclusion($u, $s, $ref, $this->exclusionDraft))) {
            $this->reset('exclusionDraft');
        }
    }

    public function removeExclusion(string $exclusion, string $conversationId, string $runId): void
    {
        $ref = new ConversationRef($conversationId, $runId);
        $this->guard(fn (User $u, Server $s) => $this->chat->removeExclusion($u, $s, $ref, $exclusion));
    }

    public function clearExclusions(string $conversationId, string $runId): void
    {
        $ref = new ConversationRef($conversationId, $runId);
        $this->guard(fn (User $u, Server $s) => $this->chat->clearExclusions($u, $s, $ref));
    }
}
