<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Backups;

use SebastianBergmann\Diff\Differ;
use SebastianBergmann\Diff\Output\UnifiedDiffOutputBuilder;
use MinePilot\Models\ChangeRecord;
use MinePilot\Plans\DiffRenderer;
use MinePilot\Server\Contracts\ServerGateway;
use RuntimeException;

/**
 * Builds the diff between a change's stored snapshot (before) and the file as it is now.
 * The caller must already have checked that the user may read the file (SECURITY: AccessGuard::canRead).
 * Only reads from the server.
 */
final class ChangeDiff
{
    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly SnapshotStore $store,
    ) {
    }

    public function build(ChangeRecord $change): ChangeDiffView
    {
        $parts = [];
        $notes = [];

        foreach ($change->snapshots()->orderBy('id')->get() as $snapshot) {
            $before = $snapshot->existed ? $this->store->get($snapshot->disk_path) : '';
            if ($before === null || ($snapshot->existed && hash('sha256', $before) !== $snapshot->sha256)) {
                $notes[] = __('minepilot::history.diff.unavailable');

                continue;
            }

            $now = $this->current($change, $snapshot->path);
            if ($now === null) {
                $notes[] = __('minepilot::history.diff.not_readable');

                continue;
            }

            $diff = $this->differ($snapshot->path)->diff(DiffRenderer::lines($before), DiffRenderer::lines($now));
            $parts[] = $diff === '' ? __('minepilot::history.diff.no_change') : $diff;
        }

        if ($parts === []) {
            return new ChangeDiffView(null, $notes === [] ? __('minepilot::history.diff.empty') : implode(' ', $notes));
        }

        return new ChangeDiffView(implode("\n", $parts), $notes === [] ? null : implode(' ', $notes));
    }

    /** The current content, '' when the file is gone, null when it cannot be read. */
    private function current(ChangeRecord $change, string $path): ?string
    {
        try {
            return $this->gateway->fileExists($change->server, $path)
                ? $this->gateway->readFile($change->server, $path)
                : '';
        } catch (RuntimeException) {
            return null;
        }
    }

    private function differ(string $path): Differ
    {
        return new Differ(new UnifiedDiffOutputBuilder("--- before: {$path}\n+++ now: {$path}\n"));
    }
}
