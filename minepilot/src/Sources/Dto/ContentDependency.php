<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources\Dto;

/** A project (and optionally an exact version) another version depends on. */
final readonly class ContentDependency
{
    public function __construct(
        public string $projectId,
        public ?string $versionId = null,
        public bool $required = true,
        public ?string $name = null,
    ) {
    }
}
