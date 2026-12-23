<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** A write contained a «redacted:…» placeholder and would destroy a real secret. */
final class RedactedContentWrite extends MinePilotException
{
    public function __construct()
    {
        parent::__construct('Content contains a redaction placeholder');
    }

    public function userMessage(): string
    {
        return __('minepilot::exceptions.redacted_content_write');
    }
}
