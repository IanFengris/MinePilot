<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Security;

/**
 * Replaces secrets in text with «redacted:<key>» before it reaches the AI, the activity feed or a preview
 * (plan section 9). Redaction is idempotent. Never changes anything on the server; a write that still
 * contains a placeholder must be refused by the executor (see containsPlaceholder()).
 */
final class SecretRedactor
{
    public function __construct(private readonly RedactionRules $rules)
    {
    }

    /**
     * Redacts a file's content: whole-file secrets, secret keys of structured config files, then
     * credential-looking strings anywhere in the text.
     */
    public function redactFile(string $path, string $content): string
    {
        // SECURITY: a file that is a secret as a whole is never shown, not even in part.
        if ($this->rules->isFullySecretFile($path)) {
            return $this->rules->placeholder(basename($path));
        }

        $format = $this->rules->formatFor($path);
        if ($format !== null) {
            $content = $this->redactKeys($content, $format);
        }

        return $this->redactText($content);
    }

    /** Redacts credential-looking strings only (logs, console output, tool output, user text). */
    public function redactText(string $text): string
    {
        foreach ($this->rules->freeTextPatterns() as $label => $pattern) {
            $text = preg_replace($pattern, $this->rules->placeholder($label), $text) ?? $this->failed();
        }

        return $text;
    }

    /** True when the text still holds a «redacted: placeholder, so it must not be written back. */
    public function containsPlaceholder(string $text): bool
    {
        return str_contains($text, RedactionRules::PLACEHOLDER_OPEN);
    }

    private function redactKeys(string $content, string $format): string
    {
        $content = $this->replaceAll($this->rules->groupPatterns(), $content, $format);

        if ($format === RedactionRules::FORMAT_YAML) {
            $content = $this->redactYamlBlocks($content);
        }
        if ($format === RedactionRules::FORMAT_TOML || $format === RedactionRules::FORMAT_PROPERTIES) {
            $content = preg_replace_callback(
                RedactionRules::SECTION_PATTERN,
                fn (array $match): string => $this->rules->isSecretKey($match['key'])
                    ? $match['head'].$this->replaceAll($this->rules->patterns($format), $match['body'], $format, true)
                    : $match[0],
                $content,
            ) ?? $this->failed();
        }

        return $this->replaceAll($this->rules->patterns($format), $content, $format);
    }

    /**
     * @param  list<string>  $patterns
     * @param  bool  $all  replace every value, whatever its key is called
     */
    private function replaceAll(array $patterns, string $content, string $format, bool $all = false): string
    {
        foreach ($patterns as $pattern) {
            $content = preg_replace_callback(
                $pattern,
                fn (array $match): string => $this->redactMatch($match, $format, $all),
                $content,
            );
            if ($content === null) {
                return $this->failed();
            }
        }

        return $content;
    }

    /**
     * Everything indented below a secret key: text on the next lines, lists, and named entries whatever their
     * name is. Only on/off values and ordinary comments stay readable.
     */
    private function redactYamlBlocks(string $content): string
    {
        $isDiff = str_starts_with($content, '--- a/'); // DiffRenderer output: every line has a marker in front
        /** @var list<array{label: string, indent: int, literal: bool}> $blocks the open blocks, innermost last */
        $blocks = [];
        $out = [];

        foreach (explode("\n", $content) as $line) {
            $marker = $isDiff ? substr($line, 0, 1) : '';
            $body = substr($line, strlen($marker));
            $text = trim($body);
            $depth = strspn($body, " \t");
            if ($text === '') {
                $out[] = $line;

                continue;
            }

            while ($blocks !== [] && ! $this->isInside($blocks[array_key_last($blocks)], $depth, $text)) {
                array_pop($blocks);
            }
            $block = $blocks === [] ? null : $blocks[array_key_last($blocks)];

            if ($block !== null && $block['literal']) {
                $text = $this->rules->placeholder($block['label']);
            } elseif (preg_match('/^(?<item>(?:-[ \t]+)*)(?<key>"[^"]+"|\'[^\']+\'|[^\s#:"\'][^:]*?)(?<sep>[ \t]*:)(?:[ \t]+(?<value>.*))?$/', $text, $match) === 1) {
                $value = $match['value'] ?? '';
                $header = preg_match('/^[|>]/', $value) === 1;
                if (($value === '' || $header || $value[0] === '#') && ($block !== null || $this->rules->isSecretKey($match['key']))) {
                    $blocks[] = [
                        'label' => $this->rules->isSecretKey($match['key']) ? trim($match['key'], "\"'") : $block['label'] ?? '',
                        'indent' => $depth + strlen($match['item']),
                        'literal' => $header,
                    ];
                } elseif ($block !== null && ! $this->isHarmless($value)) {
                    $text = $match['item'].$match['key'].$match['sep'].' '.$this->rules->placeholder($block['label']);
                }
            } elseif ($block !== null && preg_match('/^(?<pre>#+[ \t]*(?:-[ \t]+|[\w.\-]+:[ \t]+)|(?:-[ \t]+)*(?!#|-$))(?<value>.+)$/', $text, $match) === 1 && ! $this->isHarmless($match['value'])) {
                $text = $match['pre'].$this->rules->placeholder($block['label']);
            }

            $out[] = $marker.substr($body, 0, $depth).$text.(str_ends_with($line, "\r") ? "\r" : '');
        }

        return implode("\n", $out);
    }

    /** @param  array{label: string, indent: int, literal: bool}  $block */
    private function isInside(array $block, int $depth, string $text): bool
    {
        // A list may stand at the same depth as its key.
        return $depth > $block['indent'] || (! $block['literal'] && $depth === $block['indent'] && str_starts_with($text, '- '));
    }

    /** Values that cannot be a secret. */
    private function isHarmless(string $value): bool
    {
        return preg_match('/^(?:true|false|yes|no|on|off|null|~|\{\}|\[\]|""|\'\')?(?:\s+#.*)?$/i', trim($value)) === 1
            || str_starts_with(trim($value, " \t\"'"), RedactionRules::PLACEHOLDER_OPEN);
    }

    /** SECURITY: fail closed when the regex engine gives up. It is a placeholder, so it is never written back. */
    private function failed(): string
    {
        return $this->rules->placeholder('redaction-failed');
    }

    /** @param array<array-key, string> $match named groups pre (optional), key, sep, value */
    private function redactMatch(array $match, string $format, bool $all): string
    {
        $label = trim($match['key'], " \t\"'");
        $value = trim($match['value']);

        // Comments (a properties value may start with "#"), already redacted values and non-secret keys stay as they are.
        if ((! $all && ! $this->rules->isSecretKey($label))
            || $this->isHarmless(rtrim($value, ','))
            || ($format !== RedactionRules::FORMAT_PROPERTIES && str_starts_with($value, '#'))
            || str_starts_with(ltrim($value, "\"'"), RedactionRules::PLACEHOLDER_OPEN)) {
            return $match[0];
        }

        $placeholder = $this->rules->placeholder($label);
        $replacement = $format === RedactionRules::FORMAT_JSON ? '"'.$placeholder.'"' : $placeholder;

        return ($match['pre'] ?? '').$match['key'].$match['sep'].$replacement;
    }
}
