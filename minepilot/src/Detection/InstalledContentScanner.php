<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Detection;

use App\Models\Server;
use MinePilot\Detection\Dto\InstalledContent;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Exceptions\GatewayFailure;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Server\Dto\FileEntry;

/**
 * Lists installed plugins, mods and packs from directory listings and file names only
 * (jar internals are not readable over Wings). Never reads file contents and never mutates the server.
 */
final class InstalledContentScanner
{
    private const PLUGINS_DIR = 'plugins';

    private const MODS_DIR = 'mods';

    private const BEHAVIOR_PACKS_DIR = 'behavior_packs';

    /** "WorldEdit-bukkit-7.3.0" => name "WorldEdit-bukkit", version "7.3.0". */
    private const NAME_VERSION_PATTERN = '/^(?<name>.+?)[-_ ]v?(?<version>\d[\w.+\-]*)$/';

    /** @var list<string> */
    private const ARCHIVE_EXTENSIONS = ['jar', 'phar'];

    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly MinecraftDetector $detector,
    ) {
    }

    /**
     * File names are private data: without read permission nothing is returned (the content list
     * comes only from folder listings, never from egg metadata).
     *
     * @param bool $callerMayReadFiles must come from AccessGuard::canRead() (file_read plus native read)
     * @param ServerSoftware|null $software when null it is detected from egg metadata and names only
     * @return list<InstalledContent>
     */
    public function scan(Server $server, bool $callerMayReadFiles, ?ServerSoftware $software = null): array
    {
        if (! $callerMayReadFiles) {
            return [];
        }

        $software ??= $this->detector->detect($server, false)->software;
        return match ($software) {
            ServerSoftware::Paper, ServerSoftware::Spigot, ServerSoftware::Purpur, ServerSoftware::Velocity,
            ServerSoftware::BungeeCord, ServerSoftware::Waterfall, ServerSoftware::PocketMine => $this->archives($server, self::PLUGINS_DIR, ContentKind::Plugin, true),
            ServerSoftware::Fabric, ServerSoftware::Forge, ServerSoftware::NeoForge, ServerSoftware::Quilt => $this->archives($server, self::MODS_DIR, ContentKind::Mod, false),
            ServerSoftware::Bedrock => $this->packs($server),
            ServerSoftware::Vanilla, ServerSoftware::Unknown => [],
        };
    }

    /** @return list<InstalledContent> */
    private function archives(Server $server, string $dir, ContentKind $kind, bool $checkDataFolder): array
    {
        $entries = $this->list($server, $dir);
        $folders = $checkDataFolder ? array_map(fn (FileEntry $e): string => strtolower($e->name), array_filter($entries, fn (FileEntry $e): bool => $e->isDir)) : [];
        $content = [];

        foreach ($entries as $entry) {
            $extension = strtolower(pathinfo($entry->name, PATHINFO_EXTENSION));
            if ($entry->isDir || ! in_array($extension, self::ARCHIVE_EXTENSIONS, true)) {
                continue;
            }
            [$name, $version] = $this->splitName(pathinfo($entry->name, PATHINFO_FILENAME));
            $content[] = new InstalledContent($name, $version, $dir.'/'.$entry->name, $kind, in_array(strtolower($name), $folders, true));
        }

        return $content;
    }

    /** @return list<InstalledContent> */
    private function packs(Server $server): array
    {
        return array_values(array_map(
            fn (FileEntry $e): InstalledContent => new InstalledContent($e->name, null, self::BEHAVIOR_PACKS_DIR.'/'.$e->name, ContentKind::BehaviorPack),
            array_filter($this->list($server, self::BEHAVIOR_PACKS_DIR), fn (FileEntry $e): bool => $e->isDir),
        ));
    }

    /** @return array{string, ?string} */
    private function splitName(string $base): array
    {
        return preg_match(self::NAME_VERSION_PATTERN, $base, $m) === 1 ? [$m['name'], $m['version']] : [$base, null];
    }

    /** @return list<FileEntry> */
    private function list(Server $server, string $dir): array
    {
        try {
            return $this->gateway->listDirectory($server, $dir);
        } catch (GatewayFailure $e) {
            // Only a missing folder means "nothing installed"; an unreachable node must not look like that.
            return $e->reason === 'not_found' ? [] : throw $e;
        }
    }
}
