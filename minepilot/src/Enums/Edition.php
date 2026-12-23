<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Enums;

/** Minecraft edition family of a server. Proxies are listed separately. */
enum Edition: string
{
    case Java = 'java';
    case Bedrock = 'bedrock';
    case Proxy = 'proxy';

    public function label(): string
    {
        return __('minepilot::enums.edition.'.$this->value);
    }
}
