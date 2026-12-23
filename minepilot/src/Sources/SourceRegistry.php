<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources;

use MinePilot\Models\InstallSource;
use MinePilot\Sources\Contracts\ContentSource;

/**
 * All known content sources. Only sources an admin enabled (InstallSource rows) are ever handed out, and a
 * source that needs an API key is skipped until one is saved. To add a source: write the class, add it here
 * and to SourceKey, and add its row to MinePilotSeeder.
 */
final class SourceRegistry
{
    /** @var array<string, class-string<ContentSource>> */
    public const SOURCES = [
        SourceKey::Modrinth->value => ModrinthSource::class,
        SourceKey::CurseForge->value => CurseForgeSource::class,
        SourceKey::Spiget->value => SpigetSource::class,
        SourceKey::Hangar->value => HangarSource::class,
        SourceKey::GitHub->value => GitHubReleaseSource::class,
        SourceKey::DirectUrl->value => DirectUrlSource::class,
    ];

    /** @return list<ContentSource> */
    public function enabled(): array
    {
        $sources = [];
        foreach (InstallSource::query()->where('enabled', true)->get() as $row) {
            $source = $this->build($row);
            if ($source !== null) {
                $sources[] = $source;
            }
        }

        return $sources;
    }

    /** The source with this key, or null when it is unknown, disabled or lacks its API key. */
    public function find(string $key): ?ContentSource
    {
        $row = InstallSource::query()->where('key', $key)->where('enabled', true)->first();

        return $row === null ? null : $this->build($row);
    }

    private function build(InstallSource $row): ?ContentSource
    {
        $class = self::SOURCES[$row->key] ?? null;
        $key = SourceKey::tryFrom($row->key);
        if ($class === null || $key === null || ($key->needsApiKey() && blank($row->api_key))) {
            return null;
        }

        return app()->makeWith($class, ['apiKey' => $row->api_key]);
    }
}
