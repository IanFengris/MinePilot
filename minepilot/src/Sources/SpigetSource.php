<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources;

use MinePilot\Sources\Contracts\ContentSource;
use MinePilot\Sources\Dto\ContentFilter;
use MinePilot\Sources\Dto\ContentResult;
use MinePilot\Sources\Dto\ContentVersion;

/**
 * Spiget (SpigotMC resources). Base URL https://api.spiget.org/v2 (spiget.org/documentation, read 2026-12-22;
 * the page shows no date). A User-Agent is required (SourceHttp sends one).
 * Endpoints: GET /search/resources/{query} (field, size, fields), GET /resources/{id},
 * GET /resources/{id}/versions (size, sort), GET /resources/{id}/versions/{version}/download.
 *
 * Premium and external resources cannot be fetched through Spiget: they are "manual download required".
 * Spiget only returns the author's numeric id, so the author is shown as "user #id". No hashes are offered,
 * and Spiget has no dependency data.
 */
final class SpigetSource implements ContentSource
{
    private const BASE = 'https://api.spiget.org/v2';

    private const RESOURCE_URL = 'https://www.spigotmc.org/resources/';

    private const MAX_SIZE = 50;

    /** Spigot plugins also run on these, which is how they are tagged for the compatibility check. */
    private const LOADERS = ['spigot', 'bukkit'];

    public function __construct(private readonly SourceHttp $http, private readonly DownloadUrlGuard $guard)
    {
    }

    public function key(): string
    {
        return SourceKey::Spiget->value;
    }

    public function search(string $query, ContentFilter $filter): array
    {
        $params = ['size' => max(1, min(self::MAX_SIZE, $filter->limit)), 'field' => 'name', 'sort' => '-downloads'];

        $results = [];
        foreach (SourceJson::objects($this->http->getJson(self::BASE.'/search/resources/'.rawurlencode($query), $params)) as $resource) {
            $id = SourceJson::string($resource['id'] ?? null);
            if ($id === '') {
                continue;
            }
            $results[] = new ContentResult(
                $this->key(),
                $id,
                SourceJson::string($resource['name'] ?? null),
                SourceJson::string($resource['tag'] ?? null),
                $this->author($resource),
                self::RESOURCE_URL.rawurlencode($id).'/',
                SourceJson::int($resource['downloads'] ?? null),
                $this->isManual($resource),
            );
        }

        return $results;
    }

    public function versions(string $projectId, ContentFilter $filter): array
    {
        $id = rawurlencode($projectId);
        $resource = SourceJson::map($this->http->getJson(self::BASE.'/resources/'.$id));
        if ($resource === []) {
            return [];
        }
        $listed = $this->http->getJson(self::BASE.'/resources/'.$id.'/versions', ['size' => max(1, min(self::MAX_SIZE, $filter->limit)), 'sort' => '-releaseDate']);

        $versions = [];
        foreach (SourceJson::objects($listed) as $raw) {
            $versionId = SourceJson::string($raw['id'] ?? null);
            $name = SourceJson::string($raw['name'] ?? null);
            $fileName = SafeFileName::clean(SafeFileName::stem(SourceJson::string($resource['name'] ?? null).'-'.$name).$this->extension($resource));
            if ($versionId === '' || $fileName === null) {
                continue;
            }
            // Without "/proxy" Spiget redirects to spigotmc.org, which answers servers with a Cloudflare challenge.
            $url = $this->isManual($resource) ? '' : $this->guard->vet(self::BASE.'/resources/'.$id.'/versions/'.rawurlencode($versionId).'/download/proxy');
            $versions[] = new ContentVersion(
                $versionId,
                $name,
                $fileName,
                $url,
                null,
                null,
                SourceJson::strings($resource['testedVersions'] ?? null),
                self::LOADERS,
                $this->author($resource),
                $this->key(),
                true,
                manualDownloadRequired: $url === '',
            );
        }

        return $versions;
    }

    public function dependencies(ContentVersion $version): array
    {
        return []; // Spiget exposes no dependency data
    }

    /** @param array<string, mixed> $resource */
    private function isManual(array $resource): bool
    {
        $file = SourceJson::map($resource['file'] ?? null);

        return ($resource['premium'] ?? false) === true
            || ($resource['external'] ?? false) === true
            || SourceJson::string($file['type'] ?? null) === '.external'
            || isset($file['externalUrl']);
    }

    /** @param array<string, mixed> $resource */
    private function extension(array $resource): string
    {
        return SourceJson::string(SourceJson::map($resource['file'] ?? null)['type'] ?? null) === '.zip' ? '.zip' : '.jar';
    }

    /** @param array<string, mixed> $resource */
    private function author(array $resource): string
    {
        $id = SourceJson::string(SourceJson::map($resource['author'] ?? null)['id'] ?? null);

        return $id === '' ? '' : trans('minepilot::sources.author_user', ['id' => $id]);
    }
}
