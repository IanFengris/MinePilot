<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources\Contracts;

use MinePilot\Sources\Dto\ContentDependency;
use MinePilot\Sources\Dto\ContentFilter;
use MinePilot\Sources\Dto\ContentResult;
use MinePilot\Sources\Dto\ContentVersion;

/** Frozen contract (plan section 7). A place plugins and mods can be found. */
interface ContentSource
{
    public function key(): string;

    /** @return list<ContentResult> */
    public function search(string $query, ContentFilter $filter): array;

    /** @return list<ContentVersion> */
    public function versions(string $projectId, ContentFilter $filter): array;

    /** @return list<ContentDependency> */
    public function dependencies(ContentVersion $version): array;
}
