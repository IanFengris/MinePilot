<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Enums;

/** What the background run of a conversation is doing right now. */
enum RunStatus: string
{
    case Idle = 'idle';
    case Running = 'running';
    case WaitingForUser = 'waiting_for_user';
    case Executing = 'executing';
    case Cancelling = 'cancelling';
    case Failed = 'failed';

    public function label(): string
    {
        return __('minepilot::enums.run_status.'.$this->value);
    }

    /** True while the browser should poll quickly (running or executing). */
    public function isPolling(): bool
    {
        return $this === self::Running || $this === self::Executing;
    }

    /** True while a queue job may still be writing to the conversation. */
    public function isBusy(): bool
    {
        return $this->isPolling() || $this === self::Cancelling;
    }
}
