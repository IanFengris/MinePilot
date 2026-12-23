<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources;

/** Defensive readers for decoded JSON from third-party APIs, which may contain anything. */
final class SourceJson
{
    public static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    public static function nullableString(mixed $value): ?string
    {
        $string = self::string($value);

        return $string === '' ? null : $string;
    }

    public static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /** @return list<array<string, mixed>> the array items of a JSON list */
    public static function objects(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    /** @return list<string> the non-empty string items of a JSON list */
    public static function strings(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(array_map(self::string(...), $value), fn (string $s): bool => $s !== ''));
    }

    /** @return array<string, mixed> */
    public static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
