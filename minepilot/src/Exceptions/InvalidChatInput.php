<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** A chat message, a model choice or an exclusion was refused. The reason is a stable code that selects the translated text. */
final class InvalidChatInput extends MinePilotException
{
    public const EMPTY_MESSAGE = 'empty_message';
    public const MESSAGE_TOO_LONG = 'message_too_long';
    public const UNKNOWN_MODEL = 'unknown_model';
    public const EMPTY_EXCLUSION = 'empty_exclusion';
    public const EXCLUSION_TOO_LONG = 'exclusion_too_long';
    public const EXCLUSIONS_FULL = 'exclusions_full';

    public function __construct(public readonly string $reason)
    {
        parent::__construct('Invalid chat input: '.$reason);
    }

    public function userMessage(): string
    {
        $limit = match ($this->reason) {
            self::EXCLUSION_TOO_LONG => (int) config('minepilot.plan_text_max_length'),
            self::EXCLUSIONS_FULL => (int) config('minepilot.conversation_max_exclusions'),
            default => (int) config('minepilot.chat_message_max_chars'),
        };

        return __('minepilot::chat.errors.'.$this->reason, ['limit' => $limit]);
    }
}
