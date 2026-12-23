<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Server\Support;

use MinePilot\Conversation\ContextMeterData;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\PendingInteraction;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\RunStatus;
use MinePilot\Plans\ConversationRef;
use MinePilot\Plans\Plan;
use MinePilot\Tools\Flow\ProposePlanTool;

/**
 * Everything one render of the chat needs. Built per request and never stored in a Livewire property.
 * The state is null when the page is blocked.
 */
final readonly class AssistantView
{
    /**
     * @param  list<StoredMessage>  $messages
     * @param  array<string, string>  $models  model id => label
     * @param  list<Banner>  $banners
     */
    public function __construct(
        public ?ConversationState $state,
        public array $banners,
        public bool $hasConnection = false,
        public array $messages = [],
        public array $models = [],
        public ?ContextMeterData $meter = null,
    ) {
    }

    /** What the cards are bound to, so an old tab never answers for a newer conversation. */
    public function ref(): ?ConversationRef
    {
        return $this->state === null ? null : ConversationRef::of($this->state);
    }

    /** True while a job may still write: the only time the page polls. */
    public function busy(): bool
    {
        return $this->state?->runStatus->isBusy() ?? false;
    }

    public function canSend(): bool
    {
        return $this->state !== null && $this->hasConnection && ! $this->busy();
    }

    public function canStop(): bool
    {
        return $this->busy() || $this->state?->runStatus === RunStatus::WaitingForUser;
    }

    public function pending(): ?PendingInteraction
    {
        return $this->state?->pending;
    }

    public function pendingPlan(): ?Plan
    {
        $id = $this->pending()?->payload[ProposePlanTool::PAYLOAD_PLAN_ID] ?? null;

        return is_string($id) ? ($this->state?->plans[$id] ?? null) : null;
    }
}
