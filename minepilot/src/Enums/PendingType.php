<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Enums;

/** Things only the user can answer. */
enum PendingType: string
{
    case ReadRequest = 'read_request';
    case Plan = 'plan';
    case ModeSwitch = 'mode_switch';

    public function label(): string
    {
        return __('minepilot::enums.pending_type.'.$this->value);
    }
}
