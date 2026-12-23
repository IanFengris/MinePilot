<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Activity;

use MinePilot\Conversation\ActivityEvent;
use MinePilot\Conversation\ConversationState;
use MinePilot\Enums\ActivityStatus;
use MinePilot\Enums\ActivityType;

/**
 * Paths the AI's tools were called with, read from the recorded tool-call inputs (argument "path").
 * The input may be cut at the storage limit, so the path is picked out with a pattern, not by decoding it all.
 */
final class FilesAccessed
{
    /** A JSON string value of the "path" argument. */
    private const PATH_PATTERN = '/"path"\s*:\s*("(?:[^"\\\\]|\\\\.)*")/';

    /** @return list<FileAccess> in the order the paths were first used */
    public function build(ConversationState $state): array
    {
        $files = [];

        foreach ($state->activity as $event) {
            $path = $this->pathOf($event);
            if ($path === null) {
                continue;
            }

            $failed = $event->status === ActivityStatus::Failed ? 1 : 0;
            $files[$path] = isset($files[$path])
                ? new FileAccess($path, $files[$path]->count + 1, $files[$path]->failedCount + $failed, $event->startedAt)
                : new FileAccess($path, 1, $failed, $event->startedAt);
        }

        return array_values($files);
    }

    private function pathOf(ActivityEvent $event): ?string
    {
        if ($event->type !== ActivityType::ToolCall || $event->input === null) {
            return null;
        }
        if (preg_match(self::PATH_PATTERN, $event->input, $match) !== 1) {
            return null;
        }

        $path = json_decode($match[1]);

        return is_string($path) && $path !== '' ? $path : null;
    }
}
