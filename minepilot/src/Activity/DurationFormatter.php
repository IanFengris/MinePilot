<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Activity;

/** Turns milliseconds into a short text such as "420 ms", "3.2 s" or "1 min 5 s". */
final class DurationFormatter
{
    private const MS_PER_SECOND = 1000;

    private const SECONDS_PER_MINUTE = 60;

    public function format(int $milliseconds): string
    {
        if ($milliseconds < self::MS_PER_SECOND) {
            return __('minepilot::activity.duration.milliseconds', ['count' => $milliseconds]);
        }

        $seconds = $milliseconds / self::MS_PER_SECOND;
        if ($seconds < self::SECONDS_PER_MINUTE) {
            return __('minepilot::activity.duration.seconds', ['count' => number_format($seconds, 1)]);
        }

        $whole = (int) floor($seconds);

        return __('minepilot::activity.duration.minutes', [
            'minutes' => intdiv($whole, self::SECONDS_PER_MINUTE),
            'seconds' => $whole % self::SECONDS_PER_MINUTE,
        ]);
    }
}
