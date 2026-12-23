<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Enums;

/** How a connection authenticates with its provider. */
enum AuthType: string
{
    case ApiKey = 'api_key';
    case OAuth = 'oauth';

    public function label(): string
    {
        return __('minepilot::enums.auth_type.'.$this->value);
    }
}
