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
 * CurseForge for Studios. Base URL https://api.curseforge.com/v1 (docs.curseforge.com/rest-api, read 2026-12-22).
 * Needs the admin's API key in the x-api-key header; without a key every call returns nothing.
 * Endpoints: GET /mods/search (gameId, searchFilter, gameVersion, modLoaderType, classId, pageSize),
 * GET /mods/{id}, GET /mods/{id}/files, GET /mods/{id}/files/{fileId}. Page size is capped at 50.
 *
 * Version ids are "{modId}:{fileId}". A file whose downloadUrl is null, or whose mod has
 * allowModDistribution=false, is "manual download required": its downloadUrl stays empty.
 * Loader names (e.g. "Paper") and game versions share the file's gameVersions list; they are split by shape.
 */
final class CurseForgeSource implements ContentSource
{
    private const BASE = 'https://api.curseforge.com/v1';

    private const GAME_ID = 432; // Minecraft

    private const CLASS_MODS = 6;

    private const CLASS_PLUGINS = 5; // "Bukkit Plugins"

    private const MAX_PAGE_SIZE = 50;

    private const SORT_POPULARITY = 2;

    /** CurseForge ModLoaderType values. */
    private const LOADER_TYPES = ['forge' => 1, 'fabric' => 4, 'quilt' => 5, 'neoforge' => 6];

    private const HASH_SHA1 = 1;

    private const RELATION_OPTIONAL = 2;

    private const RELATION_REQUIRED = 3;

    private const VERSION_SHAPE = '/^\d+\.\d+/';

    /** Tags in a file's gameVersions list that name a loader (others, such as "Java 17", are ignored). */
    private const LOADER_TAGS = ['forge', 'fabric', 'quilt', 'neoforge', 'bukkit', 'spigot', 'paper', 'purpur', 'folia', 'velocity', 'bungeecord', 'waterfall'];

    public function __construct(
        private readonly SourceHttp $http,
        private readonly DownloadUrlGuard $guard,
        private readonly ?string $apiKey = null,
    ) {
    }

    public function key(): string
    {
        return SourceKey::CurseForge->value;
    }

    public function search(string $query, ContentFilter $filter): array
    {
        $params = array_merge([
            'gameId' => self::GAME_ID,
            'searchFilter' => $query,
            'pageSize' => max(1, min(self::MAX_PAGE_SIZE, $filter->limit)),
            'sortField' => self::SORT_POPULARITY,
            'sortOrder' => 'desc',
            'classId' => $this->isPluginFilter($filter) ? self::CLASS_PLUGINS : self::CLASS_MODS,
        ], $this->versionParams($filter));

        $results = [];
        foreach (SourceJson::objects($this->get('/mods/search', $params)['data'] ?? null) as $mod) {
            $id = SourceJson::string($mod['id'] ?? null);
            if ($id === '') {
                continue;
            }
            $results[] = new ContentResult(
                $this->key(),
                $id,
                SourceJson::string($mod['name'] ?? null),
                SourceJson::string($mod['summary'] ?? null),
                $this->author($mod),
                SourceJson::nullableString(SourceJson::map($mod['links'] ?? null)['websiteUrl'] ?? null),
                SourceJson::int($mod['downloadCount'] ?? null),
                ($mod['allowModDistribution'] ?? null) === false,
            );
        }

        return $results;
    }

    public function versions(string $projectId, ContentFilter $filter): array
    {
        $mod = SourceJson::map($this->get('/mods/'.rawurlencode($projectId))['data'] ?? null);
        $distributionAllowed = ($mod['allowModDistribution'] ?? null) !== false;
        $params = ['pageSize' => max(1, min(self::MAX_PAGE_SIZE, $filter->limit))] + $this->versionParams($filter);

        $versions = [];
        foreach (SourceJson::objects($this->get('/mods/'.rawurlencode($projectId).'/files', $params)['data'] ?? null) as $file) {
            $version = $this->toVersion($projectId, $file, $this->author($mod), $distributionAllowed);
            if ($version !== null) {
                $versions[] = $version;
            }
        }

        return $versions;
    }

    public function dependencies(ContentVersion $version): array
    {
        [$modId, $fileId] = array_pad(explode(':', $version->id, 2), 2, '');
        $file = SourceJson::map($this->get('/mods/'.rawurlencode($modId).'/files/'.rawurlencode($fileId))['data'] ?? null);

        $dependencies = [];
        foreach (SourceJson::objects($file['dependencies'] ?? null) as $dependency) {
            $relation = SourceJson::int($dependency['relationType'] ?? null);
            $depId = SourceJson::string($dependency['modId'] ?? null);
            if ($depId !== '' && in_array($relation, [self::RELATION_OPTIONAL, self::RELATION_REQUIRED], true)) {
                $dependencies[] = new ContentDependency($depId, null, $relation === self::RELATION_REQUIRED);
            }
        }

        return $dependencies;
    }

    /** @param array<string, mixed> $file */
    private function toVersion(string $modId, array $file, string $author, bool $distributionAllowed): ?ContentVersion
    {
        $fileId = SourceJson::string($file['id'] ?? null);
        $fileName = SafeFileName::clean(SourceJson::string($file['fileName'] ?? null));
        if ($fileId === '' || $fileName === null) {
            return null;
        }
        $url = $distributionAllowed ? $this->guard->vet(SourceJson::nullableString($file['downloadUrl'] ?? null)) : '';
        $sha1 = null;
        foreach (SourceJson::objects($file['hashes'] ?? null) as $hash) {
            if (SourceJson::int($hash['algo'] ?? null) === self::HASH_SHA1) {
                $sha1 = SourceJson::nullableString($hash['value'] ?? null);
            }
        }
        $tags = SourceJson::strings($file['gameVersions'] ?? null);

        return new ContentVersion(
            $modId.':'.$fileId,
            SourceJson::string($file['displayName'] ?? null),
            $fileName,
            $url,
            $sha1,
            null,
            array_values(array_filter($tags, fn (string $t): bool => preg_match(self::VERSION_SHAPE, $t) === 1)),
            array_values(array_filter(array_map('strtolower', $tags), fn (string $t): bool => in_array($t, self::LOADER_TAGS, true))),
            $author,
            $this->key(),
            true,
            manualDownloadRequired: $url === '',
        );
    }

    /**
     * modLoaderType only works together with gameVersion (CurseForge docs).
     *
     * @return array<string, int|string>
     */
    private function versionParams(ContentFilter $filter): array
    {
        if ($filter->gameVersion === null) {
            return [];
        }
        $params = ['gameVersion' => $filter->gameVersion];
        $types = array_unique(array_values(array_intersect_key(self::LOADER_TYPES, array_flip(array_map('strtolower', $filter->loaders)))));
        if (count($types) === 1) { // only one can be sent; a Quilt server also runs Fabric mods, so it filters later
            $params['modLoaderType'] = $types[0];
        }

        return $params;
    }

    private function isPluginFilter(ContentFilter $filter): bool
    {
        return array_intersect(array_map('strtolower', $filter->loaders), ['bukkit', 'spigot', 'paper', 'purpur']) !== [];
    }

    /** @param array<string, mixed> $mod */
    private function author(array $mod): string
    {
        return SourceJson::string(SourceJson::objects($mod['authors'] ?? null)[0]['name'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<mixed>
     */
    private function get(string $path, array $params = []): array
    {
        if ($this->apiKey === null || $this->apiKey === '') {
            return [];
        }

        return $this->http->getJson(self::BASE.$path, $params, ['x-api-key' => $this->apiKey]) ?? [];
    }
}
