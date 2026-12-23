<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Detection;

use App\Models\Server;
use MinePilot\Detection\Dto\EggFacts;

/**
 * Reads egg metadata and startup variables from the panel database. Needs no file access.
 * Never mutates the server.
 */
final class ServerMetadataReader
{
    /** Startup variables that may hold the Minecraft version, in priority order. */
    private const VERSION_VARIABLES = ['MINECRAFT_VERSION', 'MC_VERSION', 'VERSION', 'BEDROCK_VERSION'];

    /** Values of those variables that mean "newest" and therefore are not a version. */
    private const NON_VERSION_VALUES = ['latest', 'release', 'snapshot', ''];

    /** Facts of the egg alone, without anything a single server can override (its image and startup command). */
    public function eggFacts(Server $server): EggFacts
    {
        $egg = $server->egg;

        return new EggFacts(
            $server->egg_id === null ? null : (int) $server->egg_id,
            (string) ($egg->name ?? ''),
            array_values(array_map('strval', (array) ($egg->tags ?? []))),
            array_values(array_map('strval', (array) ($egg->docker_images ?? []))),
            implode("\n", $egg->startup_commands ?? []),
        );
    }

    public function facts(Server $server): EggFacts
    {
        $egg = $server->egg;
        $images = array_values(array_map('strval', array_values((array) ($egg->docker_images ?? []))));
        $images[] = (string) $server->image;

        return new EggFacts(
            $server->egg_id === null ? null : (int) $server->egg_id,
            (string) ($egg->name ?? ''),
            array_values(array_map('strval', (array) ($egg->tags ?? []))),
            $images,
            (string) ($server->startup ?: implode("\n", $egg->startup_commands ?? [])),
        );
    }

    /** Version from the startup variables (public panel data), or null. */
    public function versionFromVariables(Server $server): ?string
    {
        $values = [];
        foreach ($server->variables as $variable) {
            $values[(string) $variable->env_variable] = trim((string) ($variable->server_value ?? $variable->default_value));
        }

        foreach (self::VERSION_VARIABLES as $name) {
            $value = $values[$name] ?? '';
            if (! in_array(strtolower($value), self::NON_VERSION_VALUES, true) && preg_match('/^\d/', $value) === 1) {
                return $value;
            }
        }

        return null;
    }
}
