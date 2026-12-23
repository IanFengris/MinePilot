<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Server\Support;

use App\Models\Server;
use Throwable;

/**
 * Tells whether the server's node runs an older Wings than recommended (R18). Unknown or unreachable
 * versions count as fine, so the banner never appears by mistake. Read-only.
 */
final class WingsVersion
{
    private const VERSION_PATTERN = '/^\d+\.\d+/';

    /** The node's version when it is older than recommended, otherwise null. */
    public function outdated(Server $server): ?string
    {
        try {
            $raw = $server->node->systemInformation()['version'] ?? null;
        } catch (Throwable) {
            return null; // The banner is a hint only; a broken node must not break the page.
        }

        $version = is_string($raw) ? ltrim($raw, 'v') : '';
        if (preg_match(self::VERSION_PATTERN, $version) !== 1) {
            return null;
        }

        return version_compare($version, (string) config('minepilot.recommended_wings_version'), '<') ? $version : null;
    }
}
