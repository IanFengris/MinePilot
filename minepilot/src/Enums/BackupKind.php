<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Enums;

/** How much protection a step needs before it runs. */
enum BackupKind: string
{
    case None = 'none';
    case FileSnapshot = 'file_snapshot';
    case Full = 'full';

    public function label(): string
    {
        return __('minepilot::enums.backup_kind.'.$this->value);
    }
}
