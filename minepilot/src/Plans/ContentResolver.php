<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use App\Models\Server;
use MinePilot\Detection\ContentKind;
use MinePilot\Detection\Dto\DetectedServer;
use MinePilot\Detection\InstalledContentScanner;
use MinePilot\Detection\MinecraftDetector;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Sources\CompatibilityChecker;
use MinePilot\Sources\LoaderMap;
use MinePilot\Sources\Dto\ContentFilter;
use MinePilot\Sources\Dto\ContentVersion;
use MinePilot\Sources\SourceRegistry;

/**
 * Turns (source, project, version) into a vetted download for this server. Uses MC-11's
 * SourceRegistry::find() and CompatibilityChecker::check(). Not final: tests extend it with a fake.
 * Reads only; the download itself is done by ContentInstallHandler through the gateway.
 */
class ContentResolver
{
    public function __construct(
        private readonly SourceRegistry $sources,
        private readonly CompatibilityChecker $checker,
        private readonly MinecraftDetector $detector,
        private readonly InstalledContentScanner $scanner,
        private readonly ContentDirectories $directories,
    ) {
    }

    /** @throws InvalidPlan */
    public function resolve(Server $server, string $sourceKey, string $projectId, string $versionId): ResolvedContent
    {
        $source = $this->sources->find($sourceKey) ?? throw new InvalidPlan('content_source', ['source' => $sourceKey]);

        // The caller (an approved plan of a user with content_manage) may read the server for this check.
        $detected = $this->detector->detect($server, true);
        $directory = $this->directories->forSoftware($detected->software)
            ?? throw new InvalidPlan('content_unsupported');

        $version = $this->findVersion($source->versions($projectId, $this->filter($detected)), $versionId);
        $this->assertDownloadable($version, $detected->software);

        $report = $this->checker->check($version, $detected, $this->scanner->scan($server, true, $detected->software));

        return new ResolvedContent($version, $directory, $report->ok, array_values(array_map('strval', $report->warnings)));
    }

    /**
     * The same filter get_content_versions used for this server (game version, loaders, plugin or mod),
     * with a larger limit so an older version the AI was shown is still found (config content_resolve_limit).
     */
    private function filter(DetectedServer $detected): ContentFilter
    {
        $kind = match ($detected->software) {
            ServerSoftware::Fabric, ServerSoftware::Forge, ServerSoftware::NeoForge, ServerSoftware::Quilt => ContentKind::Mod->value,
            ServerSoftware::Bedrock, ServerSoftware::Vanilla, ServerSoftware::Unknown => null,
            default => ContentKind::Plugin->value,
        };

        return new ContentFilter(
            gameVersion: $detected->mcVersion,
            loaders: LoaderMap::accepted($detected->software),
            kind: $kind,
            limit: (int) config('minepilot.content_resolve_limit'),
        );
    }

    /** @param list<ContentVersion> $versions */
    private function findVersion(array $versions, string $versionId): ContentVersion
    {
        foreach ($versions as $version) {
            if ($version->id === $versionId) {
                return $version;
            }
        }

        throw new InvalidPlan('content_version');
    }

    private function assertDownloadable(ContentVersion $version, ServerSoftware $software): void
    {
        // SECURITY: the file name comes from a third party; only a plain .jar/.phar name may reach the gateway.
        if (! $this->directories->isContentFileName($version->fileName)) {
            throw new InvalidPlan('content_file_name');
        }
        if (! $this->directories->allowsFileName($version->fileName, $software)) {
            throw new InvalidPlan('content_file_type');
        }
        if (! preg_match('#^https?://#i', $version->downloadUrl)) {
            throw new InvalidPlan('content_manual');
        }
    }
}
