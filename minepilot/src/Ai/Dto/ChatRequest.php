<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Dto;

/** Everything a provider needs for one round trip. */
final readonly class ChatRequest
{
    /**
     * @param  list<Message>  $messages
     * @param  list<ToolDefinition>  $tools
     */
    public function __construct(
        public string $model,
        public string $systemPrompt,
        public array $messages,
        public array $tools,
        public int $maxOutputTokens,
        public bool $nativeWebSearch,
    ) {
    }
}
