<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation;

/**
 * Helpers for ConversationState::$exclusions: paths or globs the user said the AI must not touch (R-3 S9).
 * "plugins/Essentials" excludes the folder and everything below it; "*.yml" matches that name at any depth;
 * "config/**" and "world*" are globs ("*" stays inside one folder name, "**" crosses folders, "?" is one character).
 * Text that is neither a path nor a glob simply never matches, so it is harmless.
 */
final class Exclusions
{
    private function __construct()
    {
    }

    /** @param list<string> $exclusions */
    public static function matches(string $path, array $exclusions): bool
    {
        $segments = self::segments($path);
        foreach ($exclusions as $exclusion) {
            if ($segments !== [] && self::matchesOne($segments, self::normalize($exclusion))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether an exclusion lies (or, for globs, could lie) BELOW $path, so deleting or moving it would take
     * excluded data along. $folder: false = only literal exclusions; true = also globs, assuming $path is a folder.
     *
     * @param  list<string>  $exclusions
     */
    public static function below(string $path, array $exclusions, bool $folder): bool
    {
        $segments = self::segments($path);
        $own = implode('/', $segments);
        foreach ($exclusions as $exclusion) {
            $pattern = self::normalize($exclusion);
            if ($pattern === '') {
                continue;
            }
            if (! str_contains($pattern, '*') && ! str_contains($pattern, '?')) {
                if ($own === '' || str_starts_with($pattern, $own.'/')) {
                    return true;
                }
            } elseif ($folder && (! str_contains($pattern, '/') || self::globReachesInto($segments, explode('/', $pattern)))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Adds new exclusions to the stored ones: trimmed, de-duplicated, capped (oldest kept, extra ones dropped).
     *
     * @param  list<string>  $existing
     * @param  list<string>  $added
     * @return list<string>
     */
    public static function merge(array $existing, array $added): array
    {
        $cap = (int) config('minepilot.conversation_max_exclusions');
        $merged = $existing;
        foreach ($added as $item) {
            $item = trim($item);
            if ($item !== '' && count($merged) < $cap && ! in_array($item, $merged, true)) {
                $merged[] = $item;
            }
        }

        return $merged;
    }

    /** @param list<string> $segments */
    private static function matchesOne(array $segments, string $pattern): bool
    {
        if ($pattern === '') {
            return false;
        }
        if (! str_contains($pattern, '*') && ! str_contains($pattern, '?')) {
            $own = implode('/', $segments);

            return $own === $pattern || str_starts_with($own, $pattern.'/');
        }

        $regex = self::globToRegex($pattern);
        // A glob without "/" is a name pattern and may match any folder or file name on the way (like .gitignore).
        $candidates = str_contains($pattern, '/') ? self::prefixes($segments) : $segments;
        foreach ($candidates as $candidate) {
            if (preg_match($regex, $candidate) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $segments  folder
     * @param  list<string>  $pattern  glob split at "/"
     */
    private static function globReachesInto(array $segments, array $pattern): bool
    {
        foreach ($segments as $i => $segment) {
            if (! isset($pattern[$i])) {
                return false;
            }
            if (str_contains($pattern[$i], '**')) {
                return true;
            }
            if (preg_match(self::globToRegex($pattern[$i]), $segment) !== 1) {
                return false;
            }
        }

        return count($pattern) > count($segments);
    }

    /**
     * @param  list<string>  $segments
     * @return list<string> "a", "a/b", "a/b/c" for [a, b, c]
     */
    private static function prefixes(array $segments): array
    {
        $prefixes = [];
        $current = '';
        foreach ($segments as $segment) {
            $current = $current === '' ? $segment : $current.'/'.$segment;
            $prefixes[] = $current;
        }

        return $prefixes;
    }

    private static function globToRegex(string $pattern): string
    {
        $regex = '';
        $length = strlen($pattern);
        for ($i = 0; $i < $length; $i++) {
            $char = $pattern[$i];
            if (substr($pattern, $i, 3) === '**/') {
                $regex .= '(?:.*/)?'; // also no folder at all: "**/secret.yml" covers "secret.yml"
                $i += 2;
            } elseif ($char === '*' && ($pattern[$i + 1] ?? '') === '*') {
                $regex .= '.*';
                $i++;
            } elseif ($char === '*') {
                $regex .= '[^/]*';
            } elseif ($char === '?') {
                $regex .= '[^/]';
            } else {
                $regex .= preg_quote($char, '#');
            }
        }

        return '#^'.$regex.'$#u';
    }

    /** @return list<string> */
    private static function segments(string $path): array
    {
        $normalized = self::normalize($path);

        return $normalized === '' ? [] : explode('/', $normalized);
    }

    private static function normalize(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $path = (string) preg_replace('#/+#', '/', $path);
        // SECURITY: "/home/container/plugins/X" means "plugins/X"; kept as typed it would protect nothing.
        $root = '/'.trim((string) config('minepilot.container_root'), '/').'/';
        if (str_starts_with($path, $root)) {
            $path = substr($path, strlen($root));
        }
        while (str_starts_with($path, './')) {
            $path = substr($path, 2);
        }

        return trim($path, '/');
    }
}
