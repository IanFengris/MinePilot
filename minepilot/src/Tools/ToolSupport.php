<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tools;

use MinePilot\Security\SecretRedactor;

/**
 * Shared helpers every tool needs: activity tracking and building the redacted, length-limited text
 * that goes back to the model. Never reads or changes the server.
 */
final class ToolSupport
{
    public function __construct(
        public readonly SecretRedactor $redactor,
        public readonly ToolActivity $activity,
    ) {
    }

    /** Output of a tool: credential-looking text is redacted (again, for file content), then cut to the configured length. */
    public function result(string $text): ToolResult
    {
        return new ToolResult($this->truncate($this->redactor->redactText($text)));
    }

    public function error(string $message): ToolResult
    {
        return new ToolResult($this->truncate($this->redactor->redactText($message)), isError: true);
    }

    public function truncate(string $text): string
    {
        $limit = (int) config('minepilot.tool_output_max_chars');
        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        return mb_substr($text, 0, $limit)."\n".__('minepilot::tools.truncated', ['limit' => $limit]);
    }
}
