<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Dto;

use MinePilot\Enums\MessageRole;

/** One message sent to a provider. */
final readonly class Message
{
    /**
     * @param  list<ImagePart>  $images
     * @param  list<ToolCall>  $toolCalls
     * @param  list<array<string, mixed>>  $reasoning  see ChatResponse::$reasoning
     */
    public function __construct(
        public MessageRole $role,
        public string $text = '',
        public array $images = [],
        public array $toolCalls = [],
        public ?string $toolCallId = null,
        public array $reasoning = [],
    ) {
    }
}
