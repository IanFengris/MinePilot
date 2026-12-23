<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Attachments\Dto;

use MinePilot\Ai\Dto\ImagePart;
use MinePilot\Attachments\AttachmentKind;

/**
 * What is sent to the model for one attachment. Text is already redacted and truncated.
 * An image that the model cannot see is flagged skipped with a note the UI shows as a warning.
 */
final readonly class AttachmentContent
{
    public function __construct(
        public string $id,
        public string $name,
        public AttachmentKind $kind,
        public ?string $text = null,
        public ?ImagePart $image = null,
        public bool $skipped = false,
        public ?string $note = null,
    ) {
    }
}
