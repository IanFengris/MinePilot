<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources;

/** Validates file names that third-party APIs hand us, before they reach any file path. */
final class SafeFileName
{
    /** @var list<string> */
    public const EXTENSIONS = ['jar', 'zip', 'phar'];

    private const PATTERN = '/^[A-Za-z0-9(\[][A-Za-z0-9._+()\[\] -]{0,200}$/';

    /**
     * The name when it is a plain .jar/.zip/.phar file name without any path part, otherwise null.
     * Whether the server can run that type is decided by ContentDirectories::allowsFileName().
     */
    public static function clean(string $name): ?string
    {
        if ($name !== basename($name) || str_contains($name, '..') || preg_match(self::PATTERN, $name) !== 1) {
            return null;
        }

        return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS, true) ? $name : null;
    }

    /** Turns a free text title into a file name stem. */
    public static function stem(string $text): string
    {
        $stem = trim((string) preg_replace('/[^A-Za-z0-9._+-]+/', '-', $text), '-.');

        return $stem === '' ? 'download' : substr($stem, 0, 100);
    }
}
