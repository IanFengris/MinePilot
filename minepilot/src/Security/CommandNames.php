<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Security;

/** Which commands one console line runs, for the risk label and the permission check. Parses text only. */
final class CommandNames
{
    private function __construct()
    {
    }

    /**
     * Lower-case names without "/" and namespace ("/minecraft:op" => "op"). For "execute" and "return" the word
     * after EVERY "run" counts too: stricter than parsing selectors, which may contain "run" themselves.
     *
     * @return list<string>
     */
    public static function of(string $command): array
    {
        $words = preg_split('/\s+/', $command, -1, PREG_SPLIT_NO_EMPTY) ?: [''];
        $names = [self::name($words[0])];
        if ($names[0] === 'execute' || $names[0] === 'return') {
            foreach ($words as $i => $word) {
                if (strtolower($word) === 'run' && isset($words[$i + 1])) {
                    $names[] = self::name($words[$i + 1]);
                }
            }
        }

        return $names;
    }

    private static function name(string $word): string
    {
        return strtolower((string) preg_replace('#^/*+(?:[\w.\-]+:)*+/*+#', '', $word));
    }
}
