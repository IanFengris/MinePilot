<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation;

use MinePilot\Ai\Dto\Message;

/** Everything one AI request is built from: the system prompt and the messages, both already redacted. */
final readonly class BuiltContext
{
    /** @param list<Message> $messages */
    public function __construct(public string $systemPrompt, public array $messages)
    {
    }
}
