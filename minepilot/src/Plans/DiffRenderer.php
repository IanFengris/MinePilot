<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use SebastianBergmann\Diff\Differ;
use SebastianBergmann\Diff\Output\UnifiedDiffOutputBuilder;

/**
 * Builds the unified diff shown on the plan card. sebastian/diff is a dev-only package in Pelican, so
 * plugin.json requires it itself (composer_packages). Pure text in, text out: never touches the server.
 *
 * SECURITY: the diff is built from the RAW old file, so it can contain secrets. It is shown to the approving
 * user only (who may read the file). MC-12 (PlanReviewer / prompt rebuild) must pass previews through
 * SecretRedactor::redactFile before the AI sees them. Truncation is by whole characters (mb_strcut), so
 * the stored text stays valid UTF-8 for Livewire/JSON.
 */
final class DiffRenderer
{
    /** Used when config('minepilot.plan_diff_max_chars') is missing. */
    private const DEFAULT_MAX_CHARS = 20000;

    public function unified(string $path, string $old, string $new): string
    {
        $header = sprintf("--- a/%s\n+++ b/%s\n", $path, $path);
        $diff = (new Differ(new UnifiedDiffOutputBuilder($header)))->diff($old, $new);

        $max = (int) config('minepilot.plan_diff_max_chars', self::DEFAULT_MAX_CHARS);
        if (strlen($diff) <= $max) {
            return $diff;
        }

        return mb_strcut($diff, 0, $max, 'UTF-8')."\n".__('minepilot::plans.diff.truncated')."\n";
    }

    /** @return array{added: int, removed: int} counts of changed lines in a unified diff */
    public function counts(string $diff): array
    {
        $added = 0;
        $removed = 0;
        foreach (explode("\n", $diff) as $line) {
            if (str_starts_with($line, '+') && ! str_starts_with($line, '+++')) {
                $added++;
            } elseif (str_starts_with($line, '-') && ! str_starts_with($line, '---')) {
                $removed++;
            }
        }

        return ['added' => $added, 'removed' => $removed];
    }
}
