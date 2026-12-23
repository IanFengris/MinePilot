<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Enums;

/** Status of a ChangeRecord (change history). */
enum ChangeStatus: string
{
    case Applied = 'applied';
    case Failed = 'failed';
    case RolledBack = 'rolled_back';
    case VerificationPending = 'verification_pending';

    public function label(): string
    {
        return __('minepilot::enums.change_status.'.$this->value);
    }
}
