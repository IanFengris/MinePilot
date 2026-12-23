<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Support;

/** Text the user approves: characters that hide or reorder text are shown as their code, such as "⟨U+202E⟩". */
final class VisibleText
{
    public static function of(string $text): string
    {
        return (string) preg_replace_callback(
            '/[\p{Cf}\x{115F}\x{1160}\x{3164}\x{FFA0}\x{2028}\x{2029}]|(?![\t\n\r])\p{Cc}/u',
            static fn (array $match): string => sprintf('⟨U+%04X⟩', mb_ord($match[0])),
            mb_scrub($text, 'UTF-8'),
        );
    }
}
