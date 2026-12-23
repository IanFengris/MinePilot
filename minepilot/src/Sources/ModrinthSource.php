<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources;

use MinePilot\Sources\Contracts\ContentSource;
use MinePilot\Sources\Dto\ContentDependency;
use MinePilot\Sources\Dto\ContentFilter;
use MinePilot\Sources\Dto\ContentResult;
use MinePilot\Sources\Dto\ContentVersion;

/**
 * Modrinth. Base URL https://api.modrinth.com/v2 (docs.modrinth.com/api, Labrinth v2.7.0, read 2026-12-22).
 * No key needed, but a unique User-Agent is required (SourceHttp sends one); 300 requests/minute per IP.
 * Endpoints: GET /search (facets, limit), GET /project/{id|slug}/version (loaders and game_versions as JSON
 * arrays in a string), GET /version/{id} (dependencies). Files carry sha1 and sha512.
 */
final class ModrinthSource implements ContentSource
{
    private const BASE = 'https://api.modrinth.com/v2';

    private const PROJECT_URL = 'https://modrinth.com/project/';

    private const MAX_LIMIT = 100;

    public function __construct(private readonly SourceHttp $http, private readonly DownloadUrlGuard $guard)
    {
    }

    public function key(): string
    {
        return SourceKey::Modrinth->value;
    }

    public function search(string $query, ContentFilter $filter): array
    {
        $facets = [];
        if ($filter->gameVersion !== null) {
            $facets[] = ['versions:'.$filter->gameVersion];
        }
        if ($filter->loaders !== []) {
            $facets[] = array_map(fn (string $loader): string => 'categories:'.$loader, $filter->loaders);
        }
        $params = ['query' => $query, 'limit' => max(1, min(self::MAX_LIMIT, $filter->limit))];
        if ($facets !== []) {
            $params['facets'] = json_encode($facets, JSON_THROW_ON_ERROR);
        }

        $results = [];
        foreach (SourceJson::objects($this->http->getJson(self::BASE.'/search', $params)['hits'] ?? null) as $hit) {
            $id = SourceJson::string($hit['project_id'] ?? null);
            if ($id === '') {
                continue;
            }
            $results[] = new ContentResult(
                $this->key(),
                $id,
                SourceJson::string($hit['title'] ?? null),
                SourceJson::string($hit['description'] ?? null),
                SourceJson::string($hit['author'] ?? null),
                self::PROJECT_URL.rawurlencode(SourceJson::string($hit['slug'] ?? null) ?: $id),
                SourceJson::int($hit['downloads'] ?? null),
            );
        }

        return $results;
    }

    public function versions(string $projectId, ContentFilter $filter): array
    {
        $params = ['include_changelog' => 'false'];
        if ($filter->loaders !== []) {
            $params['loaders'] = json_encode(array_values($filter->loaders), JSON_THROW_ON_ERROR);
        }
        if ($filter->gameVersion !== null) {
            $params['game_versions'] = json_encode([$filter->gameVersion], JSON_THROW_ON_ERROR);
        }

        $versions = [];
        foreach (SourceJson::objects($this->http->getJson(self::BASE.'/project/'.rawurlencode($projectId).'/version', $params)) as $raw) {
            $version = $this->toVersion($raw);
            if ($version !== null) {
                $versions[] = $version;
            }
        }

        return array_slice($versions, 0, max(1, $filter->limit));
    }

    public function dependencies(ContentVersion $version): array
    {
        $data = $this->http->getJson(self::BASE.'/version/'.rawurlencode($version->id));
        $dependencies = [];
        foreach (SourceJson::objects($data['dependencies'] ?? null) as $dependency) {
            $type = SourceJson::string($dependency['dependency_type'] ?? null);
            $projectId = SourceJson::string($dependency['project_id'] ?? null);
            if ($projectId === '' || ! in_array($type, ['required', 'optional'], true)) {
                continue; // "incompatible" and "embedded" are not something to install
            }
            $dependencies[] = new ContentDependency($projectId, SourceJson::nullableString($dependency['version_id'] ?? null), $type === 'required');
        }

        return $dependencies;
    }

    /** @param array<string, mixed> $raw */
    private function toVersion(array $raw): ?ContentVersion
    {
        $files = SourceJson::objects($raw['files'] ?? null);
        $primary = array_values(array_filter($files, fn (array $f): bool => ($f['primary'] ?? false) === true))[0] ?? $files[0] ?? null;
        $fileName = $primary === null ? null : SafeFileName::clean(SourceJson::string($primary['filename'] ?? null));
        $id = SourceJson::string($raw['id'] ?? null);
        if ($primary === null || $fileName === null || $id === '') {
            return null;
        }
        $hashes = SourceJson::map($primary['hashes'] ?? null);
        $url = $this->guard->vet(SourceJson::nullableString($primary['url'] ?? null));

        return new ContentVersion(
            $id,
            SourceJson::string($raw['name'] ?? null),
            $fileName,
            $url,
            SourceJson::nullableString($hashes['sha1'] ?? null),
            SourceJson::nullableString($hashes['sha512'] ?? null),
            SourceJson::strings($raw['game_versions'] ?? null),
            SourceJson::strings($raw['loaders'] ?? null),
            SourceJson::string($raw['author_id'] ?? null),
            $this->key(),
            true,
            manualDownloadRequired: $url === '',
        );
    }
}
