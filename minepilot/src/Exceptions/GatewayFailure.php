<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

use Throwable;

/** A Pelican/Wings call failed; $reason is a key of lang/en/gateway.php. Never carries daemon payloads. */
final class GatewayFailure extends MinePilotException
{
    public function __construct(public readonly string $reason, ?Throwable $previous = null)
    {
        parent::__construct('Gateway failure: '.$reason, 0, $previous);
    }

    public function userMessage(): string
    {
        return __('minepilot::gateway.'.$this->reason);
    }
}
