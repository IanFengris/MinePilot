<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Enums;

/** Power actions the AI may request through an approved plan. */
enum PowerAction: string
{
    case Start = 'start';
    case Stop = 'stop';
    case Restart = 'restart';

    public function label(): string
    {
        return __('minepilot::enums.power_action.'.$this->value);
    }
}
