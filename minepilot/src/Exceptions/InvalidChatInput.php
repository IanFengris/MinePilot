<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** A chat message or a model choice was refused. The reason is a stable code that selects the translated text. */
final class InvalidChatInput extends MinePilotException
{
    public const EMPTY_MESSAGE = 'empty_message';
    public const MESSAGE_TOO_LONG = 'message_too_long';
    public const UNKNOWN_MODEL = 'unknown_model';

    public function __construct(public readonly string $reason)
    {
        parent::__construct('Invalid chat input: '.$reason);
    }

    public function userMessage(): string
    {
        return __('minepilot::chat.errors.'.$this->reason, ['limit' => (int) config('minepilot.chat_message_max_chars')]);
    }
}
