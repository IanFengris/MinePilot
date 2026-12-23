<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Conversation;

use MinePilot\Ai\Dto\ModelInfo;

/** Values for the context meter in the chat header. */
final readonly class ContextMeterData
{
    public const STATUS_OK = 'ok';
    public const STATUS_WARN = 'warn';
    public const STATUS_NEAR = 'near';

    /** The meter turns to "warn" at this fraction of the compaction threshold. */
    private const WARN_FRACTION = 0.7;

    public function __construct(
        public int $used,
        public int $window,
        public float $ratio,
        public string $status,
    ) {
    }

    public static function from(ConversationState $state, ModelInfo $model): self
    {
        $counter = new TokenCounter();
        $ratio = $counter->ratio($state, $model);

        return new self($counter->used($state, $model), $model->contextWindow, $ratio, self::statusFor($ratio));
    }

    /** "near" from the compaction threshold on (compaction is imminent), "warn" shortly before. */
    public static function statusFor(float $ratio): string
    {
        $threshold = (float) config('minepilot.compaction_threshold');

        return match (true) {
            $ratio >= $threshold => self::STATUS_NEAR,
            $ratio >= $threshold * self::WARN_FRACTION => self::STATUS_WARN,
            default => self::STATUS_OK,
        };
    }
}
