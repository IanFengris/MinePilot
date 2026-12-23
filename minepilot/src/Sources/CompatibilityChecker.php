<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Sources;

use MinePilot\Detection\Dto\DetectedServer;
use MinePilot\Detection\Dto\InstalledContent;
use MinePilot\Enums\Edition;
use MinePilot\Sources\Dto\ContentVersion;

/**
 * Decides whether a content version fits a detected server. Pure and offline: it compares loader tags,
 * game versions and installed files, and says "could not verify" whenever either side is unknown.
 * ok=false only for known problems (wrong loader, wrong game version, duplicate, unsafe download URL).
 */
final class CompatibilityChecker
{
    public function __construct(private readonly DownloadUrlGuard $guard)
    {
    }

    /** @param list<InstalledContent> $installed */
    public function check(ContentVersion $version, DetectedServer $server, array $installed): CompatibilityReport
    {
        $warnings = [];
        $ok = $this->loaderFits($version, $server, $warnings);
        $ok = $this->gameVersionFits($version, $server, $warnings) && $ok;
        $ok = $this->notInstalled($version, $installed, $warnings) && $ok;

        $manual = $version->manualDownloadRequired || $version->downloadUrl === '';
        if ($manual) {
            $warnings[] = (string) trans('minepilot::sources.warnings.manual_download');
        } elseif (! $this->guard->isSafe($version->downloadUrl)) {
            $warnings[] = (string) trans('minepilot::sources.warnings.unsafe_download');
            $ok = false;
        }
        if (! $version->trusted) {
            $warnings[] = (string) trans('minepilot::sources.warnings.untrusted');
        }

        return new CompatibilityReport($ok, $warnings, $manual);
    }

    /** @param list<string> $warnings */
    private function loaderFits(ContentVersion $version, DetectedServer $server, array &$warnings): bool
    {
        if (! $server->isMinecraft()) {
            $warnings[] = (string) trans('minepilot::sources.warnings.software_unknown');

            return true;
        }
        $loaders = array_map('strtolower', $version->loaders);
        if ($loaders === []) {
            $warnings[] = (string) trans('minepilot::sources.warnings.loader_unknown');

            return true;
        }
        if (array_intersect($loaders, LoaderMap::accepted($server->software)) !== []) {
            return true;
        }
        $warnings[] = (string) trans('minepilot::sources.warnings.loader_mismatch', [
            'loaders' => implode(', ', $loaders),
            'software' => $server->software->label(),
        ]);

        return false;
    }

    /** @param list<string> $warnings */
    private function gameVersionFits(ContentVersion $version, DetectedServer $server, array &$warnings): bool
    {
        if ($server->edition === Edition::Proxy) {
            return true; // proxies do not run a game version of their own
        }
        if ($server->mcVersion === null) {
            $warnings[] = (string) trans('minepilot::sources.warnings.server_version_unknown');

            return true;
        }
        if ($version->gameVersions === []) {
            $warnings[] = (string) trans('minepilot::sources.warnings.game_version_unknown');

            return true;
        }
        foreach ($version->gameVersions as $supported) {
            if ($this->sameGameVersion($server->mcVersion, $supported)) {
                return true;
            }
        }
        $warnings[] = (string) trans('minepilot::sources.warnings.game_version_mismatch', [
            'supported' => implode(', ', $version->gameVersions),
            'server' => $server->mcVersion,
        ]);

        return false;
    }

    /** "1.20" and "1.20.x" cover every 1.20.* server. */
    private function sameGameVersion(string $server, string $supported): bool
    {
        $supported = preg_replace('/\.x$/i', '', trim($supported)) ?? $supported;

        return $server === $supported || str_starts_with($server, $supported.'.');
    }

    /**
     * @param list<InstalledContent> $installed
     * @param list<string> $warnings
     */
    private function notInstalled(ContentVersion $version, array $installed, array &$warnings): bool
    {
        $stem = strtolower(pathinfo($version->fileName, PATHINFO_FILENAME));
        $ok = true;
        foreach ($installed as $content) {
            if (strcasecmp(basename($content->file), $version->fileName) === 0) {
                $warnings[] = (string) trans('minepilot::sources.warnings.duplicate_file', ['file' => $content->file]);
                $ok = false;
                // Only platform words and a version may follow the name: "create-1.2.jar" does not stand in the way of "create-additions-1.0.jar".
            } elseif ($content->name !== '' && preg_match('/^'.preg_quote(strtolower($content->name), '/').'(?:[-_ .](?:bukkit|spigot|paper|folia|fabric|forge|neoforge|quilt|velocity|bungee(?:cord)?))*(?:[-_ .]?v?\d[\w.+\-]*)?$/', $stem) === 1) {
                $warnings[] = (string) trans('minepilot::sources.warnings.duplicate_name', ['name' => $content->name, 'file' => $content->file]);
                $ok = false;
            }
        }

        return $ok;
    }
}
