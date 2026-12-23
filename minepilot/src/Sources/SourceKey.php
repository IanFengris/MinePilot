<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources;

/** Stable keys of the content sources (also the key column of minepilot_install_sources). */
enum SourceKey: string
{
    case Modrinth = 'modrinth';
    case CurseForge = 'curseforge';
    case Spiget = 'spiget';
    case Hangar = 'hangar';
    case GitHub = 'github';
    case DirectUrl = 'direct_url';

    public function label(): string
    {
        return __('minepilot::sources.names.'.$this->value);
    }

    /** Sources that only work with an admin supplied API key. */
    public function needsApiKey(): bool
    {
        return $this === self::CurseForge;
    }
}
