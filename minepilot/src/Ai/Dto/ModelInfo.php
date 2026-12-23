<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Ai\Dto;

use MinePilot\Enums\ModelTier;

/** A selectable model with its capabilities. */
final readonly class ModelInfo
{
    public function __construct(
        public string $id,
        public string $label,
        public ModelTier $tier,
        public int $contextWindow,
        public bool $supportsImages,
        public bool $supportsTools,
    ) {
    }
}
