<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Dto;

/** An image attached to a message, already base64 encoded. */
final readonly class ImagePart
{
    public function __construct(public string $mimeType, public string $base64Data)
    {
    }
}
