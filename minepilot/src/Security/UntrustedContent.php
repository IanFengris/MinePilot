<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Security;

/**
 * Wraps text that came from outside (web pages, search results) so the model can tell data from
 * instructions. The wrapper is explained in resources/prompts/security_rules.md. Never decides
 * anything: wrapped text has no authority.
 */
final class UntrustedContent
{
    public const TAG = 'untrusted_web_content';

    private function __construct()
    {
    }

    /** Returns <untrusted_web_content source="…">…</untrusted_web_content>. */
    public static function wrap(string $source, string $text): string
    {
        // SECURITY: no "<" survives in the text or the attribute, so the content can neither close
        // this tag nor open a fake one (case, spaces and look-alike spellings do not matter).
        // Control characters are dropped so they cannot hide markup from a reader.
        return '<'.self::TAG.' source="'.self::escape($source, true).'">'."\n"
            .self::escape($text, false)."\n"
            .'</'.self::TAG.'>';
    }

    private static function escape(string $value, bool $attribute): string
    {
        $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
        $map = ['<' => '&lt;'];
        if ($attribute) {
            $map += ['"' => '&quot;', "\n" => ' ', "\r" => ' '];
        }

        return strtr($value, $map);
    }
}
