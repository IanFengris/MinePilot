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
 * Hangar (PaperMC plugin repository). Base URL https://hangar.papermc.io/api/v1 (hangar.papermc.io/api-docs,
 * "Open Beta", read 2026-12-22; no doc date shown). Public read access needs no key.
 * Endpoints: GET /projects (q, limit, platform), GET /projects/{slug}/versions (platform, platformVersion, limit),
 * GET /projects/{slug}/versions/{name}. Lists come as {pagination, result}.
 *
 * Version ids are "{slug}/{versionName}". Per version one platform is picked: the first one matching the
 * filter's loaders, else the first one offered. Downloads that only have an externalUrl are "manual download
 * required". Hangar provides sha256 only.
 */
final class HangarSource implements ContentSource
{
    private const BASE = 'https://hangar.papermc.io/api/v1';

    private const SITE = 'https://hangar.papermc.io/';

    private const MAX_LIMIT = 25;

    public function __construct(private readonly SourceHttp $http, private readonly DownloadUrlGuard $guard)
    {
    }

    public function key(): string
    {
        return SourceKey::Hangar->value;
    }

    public function search(string $query, ContentFilter $filter): array
    {
        $params = ['q' => $query, 'limit' => max(1, min(self::MAX_LIMIT, $filter->limit))];
        $platform = $this->platform($filter);
        if ($platform !== null) {
            $params['platform'] = $platform;
        }

        $results = [];
        foreach (SourceJson::objects($this->http->getJson(self::BASE.'/projects', $params)['result'] ?? null) as $project) {
            $namespace = SourceJson::map($project['namespace'] ?? null);
            $slug = SourceJson::string($namespace['slug'] ?? null);
            if ($slug === '') {
                continue;
            }
            $owner = SourceJson::string($namespace['owner'] ?? null);
            $results[] = new ContentResult(
                $this->key(),
                $slug,
                SourceJson::string($project['name'] ?? null),
                SourceJson::string($project['description'] ?? null),
                $owner,
                self::SITE.rawurlencode($owner).'/'.rawurlencode($slug),
                SourceJson::int(SourceJson::map($project['stats'] ?? null)['downloads'] ?? null),
            );
        }

        return $results;
    }

    public function versions(string $projectId, ContentFilter $filter): array
    {
        $params = ['limit' => max(1, min(self::MAX_LIMIT, $filter->limit))];
        $platform = $this->platform($filter);
        if ($platform !== null) {
            $params['platform'] = $platform;
            if ($filter->gameVersion !== null) {
                $params['platformVersion'] = $filter->gameVersion;
            }
        }

        $versions = [];
        foreach (SourceJson::objects($this->http->getJson(self::BASE.'/projects/'.rawurlencode($projectId).'/versions', $params)['result'] ?? null) as $raw) {
            $version = $this->toVersion($projectId, $raw, $platform);
            if ($version !== null) {
                $versions[] = $version;
            }
        }

        return $versions;
    }

    public function dependencies(ContentVersion $version): array
    {
        [$slug, $name] = array_pad(explode('/', $version->id, 2), 2, '');
        $raw = $this->http->getJson(self::BASE.'/projects/'.rawurlencode($slug).'/versions/'.rawurlencode($name)) ?? [];

        $dependencies = [];
        foreach (SourceJson::map($raw['pluginDependencies'] ?? null) as $platformDependencies) {
            foreach (SourceJson::objects($platformDependencies) as $dependency) {
                $depName = SourceJson::string($dependency['name'] ?? null);
                $depSlug = SourceJson::string(SourceJson::map($dependency['namespace'] ?? null)['slug'] ?? null);
                if ($depName !== '' && $depSlug !== '') { // dependencies hosted elsewhere have no Hangar project
                    $dependencies[] = new ContentDependency($depSlug, null, ($dependency['required'] ?? false) === true, $depName);
                }
            }
        }

        return $dependencies;
    }

    /** @param array<string, mixed> $raw */
    private function toVersion(string $slug, array $raw, ?string $wanted): ?ContentVersion
    {
        $name = SourceJson::string($raw['name'] ?? null);
        $downloads = SourceJson::map($raw['downloads'] ?? null);
        $platform = $wanted !== null && isset($downloads[$wanted]) ? $wanted : (string) array_key_first($downloads);
        $download = SourceJson::map($downloads[$platform] ?? null);
        $info = SourceJson::map($download['fileInfo'] ?? null);
        $fileName = SafeFileName::clean(SourceJson::string($info['name'] ?? null));
        if ($name === '' || $fileName === null) {
            return null;
        }
        $url = $this->guard->vet(SourceJson::nullableString($download['downloadUrl'] ?? null));

        return new ContentVersion(
            $slug.'/'.$name,
            $name,
            $fileName,
            $url,
            null,
            null,
            SourceJson::strings(SourceJson::map($raw['platformDependencies'] ?? null)[$platform] ?? null),
            [strtolower($platform)],
            SourceJson::string($raw['author'] ?? null),
            $this->key(),
            true,
            SourceJson::nullableString($info['sha256Hash'] ?? null),
            $url === '',
        );
    }

    /** The Hangar platform name (PAPER, WATERFALL, VELOCITY) for the first matching loader. */
    private function platform(ContentFilter $filter): ?string
    {
        foreach ($filter->loaders as $loader) {
            $loader = strtolower($loader);
            if (in_array($loader, ['paper', 'spigot', 'bukkit', 'purpur'], true)) {
                return 'PAPER';
            }
            if (in_array($loader, ['velocity', 'waterfall'], true)) {
                return strtoupper($loader);
            }
        }

        return null;
    }
}
