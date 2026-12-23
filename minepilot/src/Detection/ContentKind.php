<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Detection;

/** What an InstalledContent entry is. */
enum ContentKind: string
{
    case Plugin = 'plugin';
    case Mod = 'mod';
    case BehaviorPack = 'behavior_pack';

    public function label(): string
    {
        return __('minepilot::detection.content_kind.'.$this->value);
    }
}
