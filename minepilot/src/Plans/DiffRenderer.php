<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use MinePilot\Plans\Exceptions\InvalidPlan;
use SebastianBergmann\Diff\Differ;
use SebastianBergmann\Diff\Output\UnifiedDiffOutputBuilder;

/**
 * Builds the unified diff shown on the plan card. sebastian/diff is a dev-only package in Pelican, so
 * plugin.json requires it itself (composer_packages). Pure text in, text out: never touches the server.
 *
 * SECURITY: the diff is built from the RAW old file, so it can contain secrets. It is shown to the approving
 * user only (who may read the file). MC-12 (PlanReviewer / prompt rebuild) must pass previews through
 * SecretRedactor::redactFile before the AI sees them. A diff over the cap is refused, never cut: the user
 * must see everything they approve. Invalid bytes are scrubbed so the stored text is valid for Livewire/JSON.
 */
final class DiffRenderer
{
    /** Used when config('minepilot.plan_diff_max_chars') is missing. */
    private const DEFAULT_MAX_CHARS = 20000;

    /** @throws InvalidPlan when the diff is longer than plan_diff_max_chars */
    public function unified(string $path, string $old, string $new): string
    {
        $header = sprintf("--- a/%s\n+++ b/%s\n", $path, $path);
        $diff = (new Differ(new UnifiedDiffOutputBuilder($header)))->diff(self::lines($old), self::lines($new));

        $max = (int) config('minepilot.plan_diff_max_chars', self::DEFAULT_MAX_CHARS);
        if (strlen($diff) > $max) {
            throw new InvalidPlan('diff_too_large', ['path' => $path, 'max' => $max]);
        }

        return mb_scrub($diff, 'UTF-8');
    }

    /**
     * Lines with their line ending. The differ would split a string with "\R" on bytes, which cuts characters
     * that contain byte 0x85, such as "✅".
     *
     * @return list<string>
     */
    public static function lines(string $text): array
    {
        return preg_split('/(?<=\n)|(?<=\r)(?!\n)/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** @return array{added: int, removed: int} counts of changed lines in a unified diff */
    public function counts(string $diff): array
    {
        $added = 0;
        $removed = 0;
        // The first two lines name the file. Later "---" or "+++" are changed lines, such as a YAML separator.
        foreach (array_slice(explode("\n", $diff), 2) as $line) {
            if (str_starts_with($line, '+')) {
                $added++;
            } elseif (str_starts_with($line, '-')) {
                $removed++;
            }
        }

        return ['added' => $added, 'removed' => $removed];
    }
}
