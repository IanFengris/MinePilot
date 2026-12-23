<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Attachments\Dto;

/**
 * An attachment together with where it lives on the disk and, for "pick from server files", its server path and
 * (when the pick added a read grant) the time of that grant.
 */
final readonly class StoredAttachment
{
    public function __construct(
        public Attachment $attachment,
        public string $relativePath,
        public ?string $sourcePath = null,
        public ?string $grantedAt = null,
    ) {
    }
}
