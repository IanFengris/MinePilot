<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Dto;

/** Outcome of "Test connection". The message must never contain credentials. */
final readonly class ConnectionTestResult
{
    public function __construct(public bool $ok, public string $message = '')
    {
    }
}
