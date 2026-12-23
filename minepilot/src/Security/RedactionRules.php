<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Security;

/**
 * The data behind SecretRedactor (plan section 9): which keys are secret, which free-text shapes look
 * like credentials, and how each config format is parsed line by line. Holds data only and never touches
 * content itself.
 */
final class RedactionRules
{
    /** Start and end of the placeholder that replaces a secret value: «redacted:<key>». */
    public const PLACEHOLDER_OPEN = '«redacted:';

    public const PLACEHOLDER_CLOSE = '»';

    public const FORMAT_PROPERTIES = 'properties';

    public const FORMAT_YAML = 'yaml';

    public const FORMAT_TOML = 'toml';

    public const FORMAT_JSON = 'json';

    /** Keys whose value is a secret (plan section 9). Deliberately broad: over-redacting is the safe side. */
    private const KEY_PATTERN = '/(pass(word)?|secret|token|api[_-]?key|rcon\.password|forwarding[-.]secret|management-server-secret)/i';

    /** Files that are secrets as a whole (Velocity's forwarding secret). Compared case-insensitively. */
    private const FULLY_REDACTED_FILES = ['forwarding.secret'];

    /** @var array<string, string> file extension => format */
    private const EXTENSIONS = [
        'properties' => self::FORMAT_PROPERTIES,
        'conf' => self::FORMAT_PROPERTIES,
        'cfg' => self::FORMAT_PROPERTIES,
        'ini' => self::FORMAT_PROPERTIES,
        'env' => self::FORMAT_PROPERTIES,
        'yml' => self::FORMAT_YAML,
        'yaml' => self::FORMAT_YAML,
        'toml' => self::FORMAT_TOML,
        'json' => self::FORMAT_JSON,
    ];

    /**
     * One regex per format with the named groups "key", "sep" and "value" (and optionally "pre").
     * The value group is replaced; everything else is kept as it was. "pre" also takes the "+"/"-" marker of
     * a diff line.
     *
     * @var array<string, string>
     */
    private const LINE_PATTERNS = [
        self::FORMAT_PROPERTIES => '/^(?<pre>[+\-]?+[ \t]*+)(?<key>[^\s#!=:][^=:\r\n]*?)(?<sep>[ \t]*[=:][ \t]*)(?<value>[^\r\n]+)/m',
        self::FORMAT_YAML => '/^(?<pre>[+\-]?+[ \t]*(?:-[ \t]+)?)(?<key>"[^"\r\n]+"|\'[^\'\r\n]+\'|[^\s#:\'"][^:\r\n]*?)(?<sep>[ \t]*:[ \t]+)(?<value>[^\r\n]+)/m',
        self::FORMAT_TOML => '/^(?<pre>[+\-]?+[ \t]*+)(?<key>[A-Za-z0-9_.\-"\']+)(?<sep>[ \t]*=[ \t]*)(?<value>[^\r\n]+)/m',
        self::FORMAT_JSON => '/"(?<key>[^"\\\\\r\n]+)"(?<sep>\s*:\s*)(?<value>"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"|-?[\w.+\-]+)/',
    ];

    /**
     * Credential shapes that are redacted anywhere, in any text. The array key is the placeholder label.
     * The "sk-" pattern must not start inside a word ("task-...").
     *
     * @var array<string, string>
     */
    private const FREE_TEXT_PATTERNS = [
        'api_key' => '/(?<![A-Za-z0-9])sk-[A-Za-z0-9_\-]{20,}/',
        'github_token' => '/ghp_[A-Za-z0-9]{36}/',
        'jwt' => '/eyJ[\w-]+\.[\w-]+\.[\w-]+/',
    ];

    public function isSecretKey(string $key): bool
    {
        return preg_match(self::KEY_PATTERN, $key) === 1;
    }

    /** Format of a config file by its extension, or null when the file is not structured config. */
    public function formatFor(string $path): ?string
    {
        $name = $this->originalName($path);
        if (str_starts_with($name, '.env.')) {
            return self::FORMAT_PROPERTIES;
        }

        return self::EXTENSIONS[pathinfo($name, PATHINFO_EXTENSION)] ?? null;
    }

    public function linePattern(string $format): string
    {
        return self::LINE_PATTERNS[$format];
    }

    /** @return array<string, string> placeholder label => regex */
    public function freeTextPatterns(): array
    {
        return self::FREE_TEXT_PATTERNS;
    }

    /** The whole file is a secret, so no part of it may be shown. */
    public function isFullySecretFile(string $path): bool
    {
        return in_array($this->originalName($path), self::FULLY_REDACTED_FILES, true);
    }

    /** Lower-case file name without backup suffixes: "server.properties.bak" => "server.properties". */
    private function originalName(string $path): string
    {
        $name = strtolower(basename($path));
        do {
            $before = $name;
            // Keep the name on a regex error: an emptied name would skip redaction altogether.
            $name = preg_replace('/(?:~|\.(?:bak|old|orig|backup|save|disabled)\d*+|[._\-]\d++)$/', '', $name) ?? $name;
            // ".txt" is only a backup suffix when a known file name is left.
            if (str_ends_with($name, '.txt')) {
                $rest = $this->originalName(substr($name, 0, -4));
                if (isset(self::EXTENSIONS[pathinfo($rest, PATHINFO_EXTENSION)]) || in_array($rest, self::FULLY_REDACTED_FILES, true)) {
                    $name = $rest;
                }
            }
        } while ($name !== $before);

        return $name;
    }

    /** The placeholder for one key, e.g. «redacted:rcon.password». */
    public function placeholder(string $key): string
    {
        return self::PLACEHOLDER_OPEN.$key.self::PLACEHOLDER_CLOSE;
    }
}
