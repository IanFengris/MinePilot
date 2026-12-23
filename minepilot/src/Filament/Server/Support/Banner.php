<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Server\Support;

/** One notice above the chat. The level is a Filament colour name. Holds data only. */
final readonly class Banner
{
    public const LEVEL_WARNING = 'warning';
    public const LEVEL_DANGER = 'danger';

    public function __construct(
        public string $level,
        public string $message,
        public ?string $actionLabel = null,
        public ?string $actionUrl = null,
    ) {
    }
}
