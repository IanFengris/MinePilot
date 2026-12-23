<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Providers;

use stdClass;

/** Converts tool-call arguments between provider wire formats and PHP arrays. Pure helpers. */
final class ToolArguments
{
    private function __construct()
    {
    }

    /**
     * @param  mixed  $raw  a JSON string, an already decoded array or anything else (= no arguments)
     * @return array<string, mixed>
     */
    public static function decode(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (! is_string($raw) || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * An empty PHP array would be sent as JSON "[]", but every provider expects an object.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>|stdClass
     */
    public static function asObject(array $arguments): array|stdClass
    {
        return $arguments === [] ? new stdClass() : $arguments;
    }

    /** @param array<string, mixed> $arguments */
    public static function toJson(array $arguments): string
    {
        return json_encode(self::asObject($arguments), JSON_THROW_ON_ERROR);
    }
}
