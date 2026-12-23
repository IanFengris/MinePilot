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
 * GitHub release assets. Base URL https://api.github.com (docs.github.com/en/rest/releases/releases, read 2026-12-22).
 * Endpoints: GET /repos/{owner}/{repo} and GET /repos/{owner}/{repo}/releases (per_page max 100). Unauthenticated
 * (60 requests/hour per IP). Sent with Accept application/vnd.github+json and X-GitHub-Api-Version.
 *
 * The "query" and the project id are an "owner/repo" string; anything else returns nothing. Drafts and
 * pre-releases are skipped; every .jar/.zip asset is one version. GitHub says nothing about game versions or
 * loaders, so those lists are empty ("could not verify"), and the asset's sha256 digest is used when present.
 * Assets are written by the repo owner, so trusted=false.
 */
final class GitHubReleaseSource implements ContentSource
{
    private const BASE = 'https://api.github.com';

    private const API_VERSION = '2022-11-28';

    private const REPO_PATTERN = '/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/';

    private const MAX_PER_PAGE = 100;

    private const SHA256_PREFIX = 'sha256:';

    public function __construct(private readonly SourceHttp $http, private readonly DownloadUrlGuard $guard)
    {
    }

    public function key(): string
    {
        return SourceKey::GitHub->value;
    }

    public function search(string $query, ContentFilter $filter): array
    {
        $repo = trim($query);
        if (preg_match(self::REPO_PATTERN, $repo) !== 1) {
            return [];
        }
        $data = $this->http->getJson(self::BASE.'/repos/'.$repo, [], $this->headers());
        if ($data === null || SourceJson::string($data['full_name'] ?? null) === '') {
            return [];
        }

        return [new ContentResult(
            $this->key(),
            SourceJson::string($data['full_name']),
            SourceJson::string($data['name'] ?? null),
            SourceJson::string($data['description'] ?? null),
            SourceJson::string(SourceJson::map($data['owner'] ?? null)['login'] ?? null),
            SourceJson::nullableString($data['html_url'] ?? null),
        )];
    }

    public function versions(string $projectId, ContentFilter $filter): array
    {
        if (preg_match(self::REPO_PATTERN, $projectId) !== 1) {
            return [];
        }
        $releases = $this->http->getJson(self::BASE.'/repos/'.$projectId.'/releases', ['per_page' => self::MAX_PER_PAGE], $this->headers());

        $versions = [];
        foreach (SourceJson::objects($releases) as $release) {
            if (($release['draft'] ?? false) === true || ($release['prerelease'] ?? false) === true) {
                continue;
            }
            foreach (SourceJson::objects($release['assets'] ?? null) as $asset) {
                $version = $this->toVersion($release, $asset);
                if ($version !== null) {
                    $versions[] = $version;
                }
            }
        }

        return array_slice($versions, 0, max(1, $filter->limit));
    }

    public function dependencies(ContentVersion $version): array
    {
        return []; // GitHub releases carry no dependency data
    }

    /**
     * @param array<string, mixed> $release
     * @param array<string, mixed> $asset
     */
    private function toVersion(array $release, array $asset): ?ContentVersion
    {
        $fileName = SafeFileName::clean(SourceJson::string($asset['name'] ?? null));
        $id = SourceJson::string($asset['id'] ?? null);
        if ($fileName === null || $id === '') {
            return null;
        }
        $digest = SourceJson::string($asset['digest'] ?? null);
        $url = $this->guard->vet(SourceJson::nullableString($asset['browser_download_url'] ?? null));

        return new ContentVersion(
            $id,
            SourceJson::string($release['name'] ?? null) ?: SourceJson::string($release['tag_name'] ?? null),
            $fileName,
            $url,
            null,
            null,
            [],
            [],
            SourceJson::string(SourceJson::map($release['author'] ?? null)['login'] ?? null),
            $this->key(),
            false,
            str_starts_with($digest, self::SHA256_PREFIX) ? substr($digest, strlen(self::SHA256_PREFIX)) : null,
            $url === '',
        );
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return ['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => self::API_VERSION];
    }
}
