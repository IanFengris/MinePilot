<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools;

use MinePilot\Conversation\PendingInteraction;

/**
 * Result of a tool call. A non-null $pending pauses the turn for the user. A non-null $afterSave is run by
 * ToolRunner once this result is stored (for example to queue background jobs that need the saved result).
 */
final readonly class ToolResult
{
    /**
     * @param  string  $forAi  text returned to the model (already redacted)
     */
    public function __construct(
        public string $forAi,
        public bool $isError = false,
        public ?PendingInteraction $pending = null,
        public ?\Closure $afterSave = null,
    ) {
    }
}
