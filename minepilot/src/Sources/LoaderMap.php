<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources;

use MinePilot\Enums\ServerSoftware;

/** Which content loader tags a server software can run (the tags sources use, lower case). */
final class LoaderMap
{
    /** @return list<string> empty when the software runs no plugins or mods */
    public static function accepted(ServerSoftware $software): array
    {
        return match ($software) {
            ServerSoftware::Paper => ['paper', 'spigot', 'bukkit'],
            ServerSoftware::Purpur => ['purpur', 'paper', 'spigot', 'bukkit'],
            ServerSoftware::Spigot => ['spigot', 'bukkit'],
            ServerSoftware::Fabric => ['fabric'],
            ServerSoftware::Quilt => ['quilt', 'fabric'],
            ServerSoftware::Forge => ['forge'],
            ServerSoftware::NeoForge => ['neoforge'],
            ServerSoftware::Velocity => ['velocity'],
            ServerSoftware::BungeeCord => ['bungeecord', 'bungee'],
            ServerSoftware::Waterfall => ['waterfall', 'bungeecord', 'bungee'],
            default => [],
        };
    }
}
