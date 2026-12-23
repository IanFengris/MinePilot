<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Enums;

/** Rough capability/cost tier used by "Auto" model selection. */
enum ModelTier: string
{
    case Light = 'light';
    case Standard = 'standard';
    case Reasoning = 'reasoning';

    public function label(): string
    {
        return __('minepilot::enums.model_tier.'.$this->value);
    }
}
