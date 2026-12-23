<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

use Throwable;

/** The file is larger than minepilot.max_file_read_bytes, so it is not read. */
final class FileTooLarge extends MinePilotException
{
    public function __construct(public readonly int $size, public readonly int $limit, ?Throwable $previous = null)
    {
        parent::__construct('File too large', 0, $previous);
    }

    public function userMessage(): string
    {
        return __('minepilot::gateway.file_too_large', ['size' => $this->size, 'limit' => $this->limit]);
    }
}
