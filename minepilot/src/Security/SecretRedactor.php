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
        if ($format === RedactionRules::FORMAT_YAML) {
            $content = $this->redactYamlBlocks($content);
        }

        foreach ($this->rules->patterns($format) as $pattern) {
            $content = preg_replace_callback(
                $pattern,
                fn (array $match): string => $this->redactMatch($match, $format),
                $content,
            );
            if ($content === null) {
                return $this->failed();
            }
        }

        return $content;
    }

    /**
     * YAML values below their key: "password:" or "password: |" followed by indented text, and lists. Keys inside
     * such a block are judged on their own by the line pattern.
     */
    private function redactYamlBlocks(string $content): string
    {
        $isDiff = str_starts_with($content, '--- a/'); // DiffRenderer output: every line has a marker in front
        $label = null;
        $indent = 0;
        $literal = false;
        $out = '';

        foreach (explode("\n", $content) as $number => $line) {
            $marker = $isDiff ? substr($line, 0, 1) : '';
            $body = substr($line, strlen($marker));
            $text = trim($body);
            $depth = strspn($body, " \t");
            $out .= $number === 0 ? '' : "\n";

            if ($label !== null && $text !== '') {
                $inside = $depth > $indent || (! $literal && $depth === $indent && str_starts_with($text, '- '));
                $label = $inside ? $label : null;
                $item = $inside && ! $literal && preg_match('/^(?:-[ \t]+)+/', $text, $match) === 1 ? $match[0] : '';
                if ($inside && ($literal || preg_match('/^(?:#|(?:"[^"]*"|\'[^\']*\'|[^\s"\'#:][^:]*):(?:\s|$))/', substr($text, strlen($item))) !== 1)) {
                    $out .= $marker.substr($body, 0, $depth).$item.$this->rules->placeholder($label).(str_ends_with($line, "\r") ? "\r" : '');

                    continue;
                }
            }

            if (preg_match('/^((?:-[ \t]+)*)("[^"]+"|\'[^\']+\'|[^\s#:"\'][^:]*?)[ \t]*:(?:[ \t]+([|>#].*))?$/', $text, $match) === 1
                && $this->rules->isSecretKey($match[2])) {
                $label = trim($match[2], "\"'");
                $indent = $depth + strlen($match[1]);
                $literal = in_array($match[3][0] ?? '', ['|', '>'], true);
            }
            $out .= $line;
        }

        return $out;
    }

    /** SECURITY: fail closed when the regex engine gives up. It is a placeholder, so it is never written back. */
    private function failed(): string
    {
        return $this->rules->placeholder('redaction-failed');
    }

    /** @param array<array-key, string> $match named groups pre (optional), key, sep, value */
    private function redactMatch(array $match, string $format): string
    {
        $label = trim($match['key'], " \t\"'");
        $value = trim($match['value']);

        // Comments (a properties value may start with "#"), already redacted values and non-secret keys stay as they are.
        if (! $this->rules->isSecretKey($label)
            || ($format !== RedactionRules::FORMAT_PROPERTIES && str_starts_with($value, '#'))
            || str_contains($value, RedactionRules::PLACEHOLDER_OPEN)) {
            return $match[0];
        }

        $placeholder = $this->rules->placeholder($label);
        $replacement = $format === RedactionRules::FORMAT_JSON ? '"'.$placeholder.'"' : $placeholder;

        return ($match['pre'] ?? '').$match['key'].$match['sep'].$replacement;
    }
}
