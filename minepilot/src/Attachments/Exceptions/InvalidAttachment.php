<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Attachments\Exceptions;

use MinePilot\Exceptions\MinePilotException;

/** An attachment was refused. The reason is a stable code that selects the translated message. */
final class InvalidAttachment extends MinePilotException
{
    public const NO_FILE = 'no_file';
    public const UPLOAD_FAILED = 'upload_failed';
    public const UNSUPPORTED_TYPE = 'unsupported_type';
    public const MIME_MISMATCH = 'mime_mismatch';
    public const TOO_LARGE = 'too_large';
    public const TOO_MANY = 'too_many';
    public const QUOTA_EXCEEDED = 'quota_exceeded';
    public const NOT_FOUND = 'not_found';
    public const UNSAFE_ENTRY = 'unsafe_entry';
    public const UNREADABLE = 'unreadable';
    public const ENTRY_NOT_TEXT = 'entry_not_text';

    /** @param array<string, int|string> $context values for the translation (sizes, limits; never file content) */
    public function __construct(public readonly string $reason, private readonly array $context = [])
    {
        parent::__construct('Invalid attachment: '.$reason);
    }

    public function userMessage(): string
    {
        return __('minepilot::attachments.errors.'.$this->reason, $this->context);
    }
}
