<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Enums;

/** Lifecycle of a plan. Only AwaitingApproval plans can be approved. */
enum PlanStatus: string
{
    case AwaitingApproval = 'awaiting_approval';
    case Approved = 'approved';
    case Executing = 'executing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Superseded = 'superseded';
    case Cancelled = 'cancelled';
    case Rejected = 'rejected';

    public function label(): string
    {
        return __('minepilot::enums.plan_status.'.$this->value);
    }

    /** An open plan is one the user can still approve or reject. */
    public function isOpen(): bool
    {
        return $this === self::AwaitingApproval;
    }

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Completed, self::Failed, self::Superseded, self::Cancelled, self::Rejected => true,
            default => false,
        };
    }
}
