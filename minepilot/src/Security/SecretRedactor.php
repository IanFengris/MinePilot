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
        $quoted = $format === RedactionRules::FORMAT_JSON;

        return preg_replace_callback(
            $this->rules->linePattern($format),
            fn (array $match): string => $this->redactMatch($match, $quoted),
            $content,
        ) ?? $this->failed();
    }

    /** SECURITY: fail closed when the regex engine gives up. It is a placeholder, so it is never written back. */
    private function failed(): string
    {
        return $this->rules->placeholder('redaction-failed');
    }

    /** @param array<array-key, string> $match named groups pre (optional), key, sep, value */
    private function redactMatch(array $match, bool $quoted): string
    {
        $label = trim($match['key'], " \t\"'");
        $value = trim($match['value']);

        // Comments, nested YAML starts, already redacted values and non-secret keys stay as they are.
        if (! $this->rules->isSecretKey($label)
            || str_starts_with($value, '#')
            || str_contains($value, RedactionRules::PLACEHOLDER_OPEN)) {
            return $match[0];
        }

        $placeholder = $this->rules->placeholder($label);
        $replacement = $quoted ? '"'.$placeholder.'"' : $placeholder;
        $key = $quoted ? '"'.$match['key'].'"' : $match['key'];

        return ($match['pre'] ?? '').$key.$match['sep'].$replacement;
    }
}
