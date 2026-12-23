<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** A web request was allowed but did not give a usable answer (status, size, type, network). */
final class WebFetchFailed extends MinePilotException
{
    /** @param string $reason key below minepilot::web.errors */
    public function __construct(private readonly string $reason, string $message = 'Web fetch failed')
    {
        parent::__construct($message);
    }

    public function userMessage(): string
    {
        return __('minepilot::web.errors.'.$this->reason);
    }
}
