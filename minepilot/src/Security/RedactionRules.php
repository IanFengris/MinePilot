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

    /** Loosely structured text: "key = value" or "key: value" anywhere on a line, and XML elements. */
    public const FORMAT_TEXT = 'text';

    /** Keys whose value is a secret (plan section 9). Deliberately broad: over-redacting is the safe side. */
    private const KEY_WORDS = '(?:(?<!by|com)pass(?!eng|ive)|pwd|secret|token|credential|(?:api|access|private|license|encryption|client)[_-]?key)';

    /** Files that are secrets as a whole (Velocity's forwarding secret). Compared case-insensitively. */
    private const FULLY_REDACTED_FILES = ['forwarding.secret', 'id_rsa', 'id_ed25519'];

    /** Key files, such as Floodgate's key.pem and Votifier's private.key. */
    private const FULLY_REDACTED_EXTENSIONS = ['pem', 'key', 'ppk'];

    /** Keys that only sound secret: the value is a file name. */
    private const HARMLESS_KEYS = ['forwarding-secret-file'];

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
        'json5' => self::FORMAT_TEXT,
        'jsonc' => self::FORMAT_TEXT,
        'hocon' => self::FORMAT_TEXT,
        'xml' => self::FORMAT_TEXT,
        'txt' => self::FORMAT_TEXT,
        'sk' => self::FORMAT_TEXT,
        'sh' => self::FORMAT_TEXT,
        'bat' => self::FORMAT_TEXT,
        'ps1' => self::FORMAT_TEXT,
    ];

    /**
     * One regex per format with the named groups "key", "sep" and "value" (and optionally "pre").
     * The value group is replaced; everything else is kept as it was. "pre" also takes the "+"/"-" marker of
     * a diff line, and the comment sign of a commented-out setting: there the key must be one word, so that
     * ordinary sentences in comments stay readable. Old Forge files put a type in front of the key ("S:password=x").
     *
     * @var array<string, string>
     */
    private const LINE_PATTERNS = [
        self::FORMAT_PROPERTIES => '/^(?<pre>[+\-]?+[ \t]*+(?:[#!;]++[ \t]*(?=[\w.\-]+[ \t]*[=:]))?(?:[A-Z]:(?=[^=\r\n]+=))?)(?<key>[^\s#!=:][^=:\r\n]*?)(?<sep>[ \t]*[=:][ \t]*)(?<value>[^\r\n]+)/m',
        self::FORMAT_YAML => '/^(?<pre>[+\-]?+[ \t]*(?:#++[ \t]*(?=(?:-[ \t]+)?["\']?[\w.\-]+["\']?[ \t]*:[ \t]))?(?:-[ \t]+)?)(?<key>"[^"\r\n]+"|\'[^\'\r\n]+\'|[^\s#:\'"][^:\r\n]*?)(?<sep>[ \t]*:[ \t]+)(?<value>[^\r\n]+)/m',
        self::FORMAT_TOML => '/^(?<pre>[+\-]?+[ \t]*+(?:#++[ \t]*)?)(?<key>[A-Za-z0-9_.\-"\']+)(?<sep>[ \t]*=[ \t]*)(?<value>"""[\s\S]*?"""[^\r\n]*|\'\'\'[\s\S]*?\'\'\'[^\r\n]*|[^\r\n]+)/m',
        self::FORMAT_JSON => '/(?<key>"[^"\\\\\r\n]+")(?<sep>\s*:\s*)(?<value>"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"|-?[\w.+\-]+)/',
        self::FORMAT_TEXT => '/(?<pre>^|[\s{,;<(]|\$(?:env:)?)(?<key>["\']?[\w.\-]+["\']?)(?<sep>[ \t]*[:=](?![:=])[ \t]*)(?<value>"(?:[^"\\\\\r\n]|\\\\.)*"|\'[^\'\r\n]*\'|[^\s,;}<>"\'\[{(][^\s,;}<>]*)/m',
    ];

    /**
     * Groups below a secret key, hidden as a whole because the names inside say nothing ("tokens": {"discord": …}):
     * brackets and braces in any nesting, and XML elements. A group without an end reaches to the end of the text.
     *
     * @var list<string>
     */
    private const GROUP_PATTERNS = [
        '/(?<key>"(?=[^"\r\n]*'.self::KEY_WORDS.')[^"\\\\\r\n]+"|(?<![\w.\-])(?=[\w.\-]*'.self::KEY_WORDS.')[\w.\-]++\'?)(?<sep>\s*[:=]\s*|[ \t]*(?=\{))(?<value>[\[{](?:[^\[\]{}"]++|"(?:[^"\\\\]|\\\\.)*+"|"|(?&value))*+(?:[\]}]|\z))/i',
        '/(?<pre><)(?<key>(?=[\w.:\-]*'.self::KEY_WORDS.')[\w.:\-]++)(?<sep>(?:\s[^<>]*)?(?<!\/)>)(?<value>[\s\S]+?)(?=<\/\k<key>\s*>|\z)/i',
    ];

    /** "[tokens]" in TOML and INI files, with all lines up to the next section. */
    public const SECTION_PATTERN = '/^(?<head>[+\- ]?[ \t]*\[+[ \t]*(?<key>[^\[\]\r\n]+?)[ \t]*\]+[^\r\n]*)(?<body>(?:\r?\n(?![+\- ]?[ \t]*\[)[^\r\n]*)*+)/m';

    /**
     * Extra places a secret can sit in, whatever the format: inline maps ("{user: a, password: b}"), URL
     * parameters ("?password=b") and environment lists ("- RCON_PASSWORD=b").
     *
     * @var list<string>
     */
    private const INLINE_PATTERNS = [
        '/(?<pre>[{,][ \t]*)(?<key>["\']?[\w.\-]+["\']?)(?<sep>[ \t]*[:=](?![:=])[ \t]*)(?<value>"(?:[^"\\\\\r\n]|\\\\.)*"|\'[^\'\r\n]*\'|[^\s,}\[{"\'][^,}\r\n]*)/',
        '/(?<pre>[?&;])(?<key>[\w.\-]+)(?<sep>=)(?<value>[^&;\s"\'<>]+)/',
        '/^(?<pre>[+\-]?[ \t]*-[ \t]+["\']?)(?<key>[\w.\-]+)(?<sep>=)(?<value>[^\r\n]+?)(?=["\']?[ \t\r]*$)/m',
    ];

    /**
     * Credential shapes that are redacted anywhere, in any text. The array key is the placeholder label.
     * The "sk-" pattern must not start inside a word ("task-...").
     *
     * @var array<string, string>
     */
    private const FREE_TEXT_PATTERNS = [
        'api_key' => '/(?<![A-Za-z0-9])sk-[A-Za-z0-9_\-]{20,}/',
        'github_token' => '/gh[pousr]_[A-Za-z0-9]{36,}|github_pat_\w{50,}/',
        'private_key' => '/-----BEGIN [A-Z0-9 ]*PRIVATE KEY-----\K[\s\S]+?(?=-----END|\z)/',
        'discord_token' => '/(?<![\w\-.])[MNO][\w\-]{23,27}\.[\w\-]{6}\.[\w\-]{27,}/',
        'telegram_token' => '/(?<![\w\-:])\d{8,10}:AA[\w\-]{33}(?![\w\-])/',
        'jwt' => '/eyJ[\w-]+\.[\w-]+\.[\w-]+/',
        'bearer_token' => '/\bBearer\s+\K[A-Za-z0-9._~+\/\-]{16,}=*/',
        'url_password' => '~\w://[^\s/:@"\'<>]*:\K[^\s/"\'<>]+(?=@)~',
        'webhook' => '~discord(?:app)?\.com/api/(?:v\d+/)?webhooks/\d+/\K[\w\-]+~i',
        'slack_webhook' => '~hooks\.slack\.com/services/\K[\w/]+~i',
    ];

    public function isSecretKey(string $key): bool
    {
        return preg_match('/'.self::KEY_WORDS.'/i', $key) === 1 && ! in_array(strtolower($key), self::HARMLESS_KEYS, true);
    }

    /** Format of a config file by its extension, or null when the file is not structured config. */
    public function formatFor(string $path): ?string
    {
        $name = $this->originalName($path);
        if (preg_match('/^\.env[._\-]/', $name) === 1) {
            return self::FORMAT_PROPERTIES;
        }

        return self::EXTENSIONS[pathinfo($name, PATHINFO_EXTENSION)] ?? null;
    }

    /** @return list<string> */
    public function groupPatterns(): array
    {
        return self::GROUP_PATTERNS;
    }

    /** @return list<string> */
    public function patterns(string $format): array
    {
        return [self::LINE_PATTERNS[$format], ...self::INLINE_PATTERNS];
    }

    /** @return array<string, string> placeholder label => regex */
    public function freeTextPatterns(): array
    {
        return self::FREE_TEXT_PATTERNS;
    }

    /** The whole file is a secret, so no part of it may be shown. */
    public function isFullySecretFile(string $path): bool
    {
        $name = $this->originalName($path);

        return in_array($name, self::FULLY_REDACTED_FILES, true)
            || in_array(pathinfo($name, PATHINFO_EXTENSION), self::FULLY_REDACTED_EXTENSIONS, true);
    }

    /** Lower-case file name without backup suffixes: "server.properties.bak" => "server.properties". */
    private function originalName(string $path): string
    {
        $name = strtolower(basename($path));
        do {
            $before = $name;
            // Keep the name on a regex error: an emptied name would skip redaction altogether.
            $name = preg_replace('/(?:~|[._\-](?:bak|old|orig|backup|save|disabled|new|tmp|temp|copy)\d*+|[._\-]\d++)$/', '', $name) ?? $name;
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
