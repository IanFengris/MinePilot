<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Dto;

/** Values used in ChatResponse::$stopReason, so no adapter or caller compares raw strings. */
final class StopReason
{
    public const END_TURN = 'end_turn';
    public const TOOL_USE = 'tool_use';
    public const MAX_TOKENS = 'max_tokens';

    private function __construct()
    {
    }
}
