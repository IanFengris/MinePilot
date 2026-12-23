<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Detection;

use App\Models\Server;
use MinePilot\Detection\Contracts\EggMappingStore;
use MinePilot\Enums\ServerSoftware;

/**
 * Decides whether a server's egg is an enabled Minecraft egg. When the egg has no mapping yet, or only
 * an automatic "Unknown" one, it runs detection first (egg metadata plus file names, no private data
 * is returned: callerMayReadFiles = false), which creates or upgrades the automatic mapping.
 * Admin-edited mappings are never touched.
 */
final class MinecraftEnabledResolver
{
    public function __construct(
        private readonly EggMappingStore $mappings,
        private readonly MinecraftDetector $detector,
    ) {
    }

    public function isEnabled(Server $server): bool
    {
        if ($server->egg_id === null) {
            return false;
        }

        $eggId = (int) $server->egg_id;
        $mapping = $this->mappings->find($eggId);

        if ($mapping === null || ($mapping->detected_automatically && $mapping->software === ServerSoftware::Unknown)) {
            $this->detector->detect($server, false);
            $mapping = $this->mappings->find($eggId);
        }

        return $mapping !== null && $mapping->enabled;
    }
}
