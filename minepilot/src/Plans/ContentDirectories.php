<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use MinePilot\Enums\ServerSoftware;

/**
 * Where plugins and mods live for each kind of server, and which file types count as installable
 * content. Pure lookup; never touches a server.
 */
final class ContentDirectories
{
    public const PLUGINS = 'plugins';
    public const MODS = 'mods';

    /** @var list<string> */
    private const FILE_SUFFIXES = ['.jar', '.phar'];

    /** Null when the software has no plugin or mod folder MinePilot can manage. */
    public function forSoftware(ServerSoftware $software): ?string
    {
        return match ($software) {
            ServerSoftware::Paper, ServerSoftware::Spigot, ServerSoftware::Purpur,
            ServerSoftware::Velocity, ServerSoftware::BungeeCord, ServerSoftware::Waterfall,
            ServerSoftware::PocketMine => self::PLUGINS,
            ServerSoftware::Fabric, ServerSoftware::Forge, ServerSoftware::NeoForge,
            ServerSoftware::Quilt => self::MODS,
            ServerSoftware::Vanilla, ServerSoftware::Bedrock, ServerSoftware::Unknown => null,
        };
    }

    /** A download must match the server: .phar is PocketMine-only, and PocketMine takes nothing else. */
    public function allowsFileName(string $name, ServerSoftware $software): bool
    {
        return $this->isContentFileName($name)
            && str_ends_with(strtolower($name), '.phar') === ($software === ServerSoftware::PocketMine);
    }

    public function isContentFolder(string $folder): bool
    {
        return $folder === self::PLUGINS || $folder === self::MODS;
    }

    /** True for a plain file name that ends in an installable suffix (.jar or .phar). */
    public function isContentFileName(string $name): bool
    {
        if ($name === '' || str_contains($name, '/') || str_contains($name, '\\')) {
            return false;
        }

        $lower = strtolower($name);
        foreach (self::FILE_SUFFIXES as $suffix) {
            if (str_ends_with($lower, $suffix)) {
                return true;
            }
        }

        return false;
    }
}
