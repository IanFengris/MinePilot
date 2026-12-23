<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources;

use MinePilot\Exceptions\UnsafeUrl;
use MinePilot\Sources\Contracts\ContentSource;
use MinePilot\Sources\Contracts\HeadProbe;
use MinePilot\Sources\Dto\ContentFilter;
use MinePilot\Sources\Dto\ContentResult;
use MinePilot\Sources\Dto\ContentVersion;
use MinePilot\Web\SafeHttp;

/**
 * Direct download URL, passed in as the query/project id. It may come from the user OR from the AI, so it is
 * untrusted and shown in full on the plan card. No API, no base URL. The URL is checked with the SSRF validator and then
 * probed with one HEAD request through SafeHttp (MC-22: SafeHttp::head). The file name comes from
 * Content-Disposition or the URL path and must be a plain .jar/.zip/.phar name. Nothing is known about game versions,
 * loaders or hashes, and the file is never trusted (trusted=false), so the checker always warns.
 */
final class DirectUrlSource implements ContentSource
{
    private const STATUS_OK_MIN = 200;

    private const STATUS_OK_MAX = 299;

    private const DISPOSITION_PATTERN = '/filename\*?=(?:UTF-8\'\')?"?([^";]+)"?/i';

    private ?HeadProbe $probe;

    public function __construct(private readonly DownloadUrlGuard $guard, ?HeadProbe $probe = null)
    {
        $this->probe = $probe;
    }

    public function key(): string
    {
        return SourceKey::DirectUrl->value;
    }

    public function search(string $query, ContentFilter $filter): array
    {
        $url = trim($query);
        $version = $this->inspect($url);
        if ($version === null) {
            return [];
        }

        return [new ContentResult($this->key(), $url, $version->fileName, trans('minepilot::sources.direct_summary'), $version->author, $url)];
    }

    public function versions(string $projectId, ContentFilter $filter): array
    {
        $version = $this->inspect(trim($projectId));

        return $version === null ? [] : [$version];
    }

    public function dependencies(ContentVersion $version): array
    {
        return [];
    }

    /** SafeHttp is resolved on first use, so listing sources never needs it. */
    private function headProbe(): HeadProbe
    {
        return $this->probe ??= new SafeHttpHeadProbe(app(SafeHttp::class));
    }

    private function inspect(string $url): ?ContentVersion
    {
        if ($this->guard->vet($url) === '') {
            return null;
        }
        try {
            $response = $this->headProbe()->head($url);
        } catch (UnsafeUrl) {
            return null;
        }
        if ($response['status'] < self::STATUS_OK_MIN || $response['status'] > self::STATUS_OK_MAX) {
            return null;
        }
        $fileName = $this->fileName($url, $response['headers']);
        if ($fileName === null) {
            return null;
        }

        return new ContentVersion(
            hash('sha256', $url),
            $fileName,
            $fileName,
            $url,
            null,
            null,
            [],
            [],
            (string) parse_url($url, PHP_URL_HOST),
            $this->key(),
            false,
        );
    }

    /** @param array<array-key, mixed> $headers */
    private function fileName(string $url, array $headers): ?string
    {
        $disposition = '';
        foreach ($headers as $name => $value) {
            if (strtolower((string) $name) === 'content-disposition') {
                $disposition = SourceJson::string(is_array($value) ? ($value[0] ?? '') : $value);
            }
        }
        if ($disposition !== '' && preg_match(self::DISPOSITION_PATTERN, $disposition, $match) === 1) {
            $fromHeader = SafeFileName::clean(rawurldecode(trim($match[1])));
            if ($fromHeader !== null) {
                return $fromHeader;
            }
        }

        return SafeFileName::clean(rawurldecode(basename((string) parse_url($url, PHP_URL_PATH))));
    }
}
