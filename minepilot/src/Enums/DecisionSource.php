<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Enums;

/** Where an entry of the dashboard's "Decisions" section comes from. */
enum DecisionSource: string
{
    case Assistant = 'assistant';
    case Reviewer = 'reviewer';

    public function label(): string
    {
        return __('minepilot::activity.decisions.source.'.$this->value);
    }
}
