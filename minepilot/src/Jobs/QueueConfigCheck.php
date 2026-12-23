<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Jobs;

/**
 * Startup check for the status banner: a message when the queue setup cannot run the assistant properly
 * (sync driver, or retry_after below the longest MinePilot job). Null when the setup is fine or unknown.
 * Read-only; it never changes the configuration.
 */
final class QueueConfigCheck
{
    /** retry_after of Laravel's database and redis connections when the app does not set one. */
    private const FRAMEWORK_DEFAULT = 90;

    public function warning(): ?string
    {
        $connection = (string) config('queue.default');
        if ($connection === 'sync') {
            return __('minepilot::chat.queue.sync');
        }

        $driver = (string) config("queue.connections.{$connection}.driver", $connection);
        $actual = config("queue.connections.{$connection}.retry_after");
        if ($actual === null && in_array($driver, ['database', 'redis'], true)) {
            $actual = self::FRAMEWORK_DEFAULT;
        }
        if ($actual === null) {
            return null; // a driver without retry_after (sqs, beanstalk): visibility is configured elsewhere
        }

        $needed = $this->needed();

        return (int) $actual < $needed
            ? __('minepilot::chat.queue.retry_after', ['connection' => $connection, 'actual' => (int) $actual, 'needed' => $needed])
            : null;
    }

    public function needed(): int
    {
        $configured = config('minepilot.queue_retry_after_min_seconds');

        return $configured !== null ? (int) $configured : JobTimeouts::longest();
    }
}
