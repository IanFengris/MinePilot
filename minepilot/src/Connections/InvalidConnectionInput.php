<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections;

use MinePilot\Exceptions\MinePilotException;

/** The user submitted something a connection cannot be built from (empty key, wrong provider...). */
final class InvalidConnectionInput extends MinePilotException
{
    public const REASON_UNSUPPORTED_PROVIDER = 'unsupported_provider';
    public const REASON_MISSING_KEY = 'missing_key';
    public const REASON_MISSING_BASE_URL = 'missing_base_url';
    public const REASON_NOT_CONNECTED = 'not_connected';
    public const REASON_UNKNOWN_MODEL = 'unknown_model';

    public function __construct(public readonly string $reason)
    {
        parent::__construct('Invalid connection input: '.$reason);
    }

    public function userMessage(): string
    {
        return __('minepilot::connections.errors.'.$this->reason);
    }
}
