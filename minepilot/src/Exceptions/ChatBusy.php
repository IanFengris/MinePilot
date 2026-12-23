<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** A new message was sent while the assistant is still working on the previous one. */
final class ChatBusy extends MinePilotException
{
    public function __construct()
    {
        parent::__construct('Conversation is busy');
    }

    public function userMessage(): string
    {
        return __('minepilot::chat.errors.busy');
    }
}
