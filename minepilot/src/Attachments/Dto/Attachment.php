<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Attachments\Dto;

use MinePilot\Attachments\AttachmentKind;

/** What the UI and ChatService know about a stored attachment (never its content). */
final readonly class Attachment
{
    public function __construct(
        public string $id,
        public string $name,
        public AttachmentKind $kind,
        public int $size,
        public string $mime,
    ) {
    }

    /** @return array{id: string, name: string, kind: string, size: int, mime: string} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'kind' => $this->kind->value,
            'size' => $this->size,
            'mime' => $this->mime,
        ];
    }
}
