<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Dto;

/** A provider's answer: text and/or tool calls. */
final readonly class ChatResponse
{
    /**
     * @param  list<ToolCall>  $toolCalls
     * @param  list<Citation>  $citations
     * @param  list<array<string, mixed>>  $reasoning  OpenRouter's signed reasoning, sent back unchanged while the turn runs
     */
    public function __construct(
        public string $text,
        public array $toolCalls,
        public Usage $usage,
        public string $stopReason,
        public array $citations = [],
        public array $reasoning = [],
    ) {
    }

    public function hasToolCalls(): bool
    {
        return $this->toolCalls !== [];
    }
}
