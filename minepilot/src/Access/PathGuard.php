<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Access;

use MinePilot\Exceptions\PathNotAllowed;

/**
 * Normalizes and vets every path the AI wants to touch (plan rule 9.5).
 * Output is relative to the container root, forward slashes, no leading slash;
 * the root itself is "" (ServerGateway adds the leading "/" for Wings).
 * The output is idempotent: normalizing it again returns it unchanged.
 * Never touches the filesystem.
 */
final class PathGuard
{
    /** Control characters including NUL. */
    private const CONTROL_CHARS = '/[\x00-\x1F\x7F]/';

    /** Percent-encoded dot, slash or backslash: a classic traversal disguise. */
    private const ENCODED_TRICKS = '/%(2e|2f|5c)/i';

    /**
     * @throws PathNotAllowed on traversal, NUL/control chars, backslashes or absolute paths outside the root
     */
    public function normalize(string $path): string
    {
        // SECURITY: reject, never "fix", anything that could hide a traversal.
        if (preg_match(self::CONTROL_CHARS, $path) === 1
            || str_contains($path, '\\')
            || preg_match(self::ENCODED_TRICKS, $path) === 1) {
            throw new PathNotAllowed($path);
        }

        $relative = str_starts_with($path, '/') ? $this->stripRoot($path) : $path;

        $segments = [];
        foreach (explode('/', $relative) as $segment) {
            if ($segment === '..') {
                throw new PathNotAllowed($path);
            }
            if ($segment !== '' && $segment !== '.') {
                $segments[] = $segment;
            }
        }

        return implode('/', $segments);
    }

    /**
     * Normalizes and additionally refuses denied paths (config minepilot.denied_paths).
     * A path is denied when it, or any parent folder, matches a glob.
     *
     * @return string the normalized path
     *
     * @throws PathNotAllowed
     */
    public function assertAllowed(string $path): string
    {
        $normalized = $this->normalize($path);

        foreach ($this->prefixes($normalized) as $prefix) {
            foreach ($this->deniedGlobs() as $glob) {
                // SECURITY: case-insensitive so ".PELICAN" cannot dodge ".pelican*".
                if (fnmatch($glob, $prefix, FNM_CASEFOLD)) {
                    throw new PathNotAllowed($path);
                }
            }
        }

        return $normalized;
    }

    /** Makes an absolute path relative to the container root, or refuses it. */
    private function stripRoot(string $path): string
    {
        $root = '/'.trim((string) config('minepilot.container_root'), '/');

        if ($path === $root || str_starts_with($path, $root.'/')) {
            return substr($path, strlen($root));
        }

        throw new PathNotAllowed($path);
    }

    /**
     * "a/b/c" becomes ["a", "a/b", "a/b/c"].
     *
     * @return list<string>
     */
    private function prefixes(string $normalized): array
    {
        $prefixes = [];
        $current = '';
        foreach ($normalized === '' ? [] : explode('/', $normalized) as $segment) {
            $current = $current === '' ? $segment : $current.'/'.$segment;
            $prefixes[] = $current;
        }

        return $prefixes;
    }

    /** @return list<string> */
    private function deniedGlobs(): array
    {
        return array_map(
            static fn (string $glob): string => ltrim($glob, '/'),
            array_values((array) config('minepilot.denied_paths', [])),
        );
    }
}
