<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Enums;

/** Conversation mode: Ask can only read, Agent can propose plans. */
enum ChatMode: string
{
    case Ask = 'ask';
    case Agent = 'agent';

    public function label(): string
    {
        return __('minepilot::enums.chat_mode.'.$this->value);
    }

    public function canPropose(): bool
    {
        return $this === self::Agent;
    }
}
