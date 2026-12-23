<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections;

/** What the AI Connections page shows as a provider's state. */
enum ConnectionStatus: string
{
    case NotConnected = 'not_connected';
    case Connected = 'connected';
    case Error = 'error';

    public function label(): string
    {
        return __('minepilot::connections.status.'.$this->value);
    }
}
