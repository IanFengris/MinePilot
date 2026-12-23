<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Fakes;

use MinePilot\Sources\Contracts\ContentSource;
use MinePilot\Sources\Dto\ContentDependency;
use MinePilot\Sources\Dto\ContentFilter;
use MinePilot\Sources\Dto\ContentResult;
use MinePilot\Sources\Dto\ContentVersion;

/** Content source for tests that returns whatever the test put into its public arrays. */
final class FakeContentSource implements ContentSource
{
    /** @var list<ContentResult> */
    public array $results = [];

    /** @var array<string, list<ContentVersion>> versions by project id */
    public array $versionsByProject = [];

    /** @var array<string, list<ContentDependency>> dependencies by version id */
    public array $dependenciesByVersion = [];

    /** @var list<string> */
    public array $searches = [];

    public function __construct(private readonly string $key = 'fake')
    {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function search(string $query, ContentFilter $filter): array
    {
        $this->searches[] = $query;

        return array_slice($this->results, 0, $filter->limit);
    }

    public function versions(string $projectId, ContentFilter $filter): array
    {
        return $this->versionsByProject[$projectId] ?? [];
    }

    public function dependencies(ContentVersion $version): array
    {
        return $this->dependenciesByVersion[$version->id] ?? [];
    }
}
