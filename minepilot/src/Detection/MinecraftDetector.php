<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Detection;

use App\Models\Server;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use MinePilot\Detection\Contracts\EggMappingStore;
use MinePilot\Detection\Dto\DetectedServer;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Support\CacheKeys;

/**
 * Recognises which Minecraft software a server runs. Reads files through the ServerGateway as the
 * system, caches the full result, and hides everything from private files unless the caller may read them.
 * Never mutates the server (it only creates EggMapping rows).
 */
final class MinecraftDetector
{
    /** Used when config('minepilot.detection_cache_minutes') is missing (plan MC-10: 10 minutes). */
    private const DEFAULT_CACHE_MINUTES = 10;

    public function __construct(
        private readonly ServerGateway $gateway,
        private readonly DetectionRules $rules,
        private readonly ServerMetadataReader $metadata,
        private readonly ServerPropertiesReader $properties,
        private readonly VersionDetector $versions,
        private readonly EggMappingStore $mappings,
    ) {
    }

    /**
     * @param bool $callerMayReadFiles true only when the acting user may read private server files.
     *        When false, file contents (server.properties values, file-derived version) are left out;
     *        software and edition (egg metadata and file names) are always returned.
     */
    public function detect(Server $server, bool $callerMayReadFiles): DetectedServer
    {
        $minutes = (int) config('minepilot.detection_cache_minutes', self::DEFAULT_CACHE_MINUTES);
        $key = CacheKeys::detection((int) $server->id, (int) $server->egg_id);
        $data = Cache::get($key);
        if (! is_array($data)) {
            $probe = new DirectoryProbe($this->gateway, $server);
            $data = $this->build($server, $probe)->toArray();
            // While the node does not answer, the result is a guess from the egg: ask again soon.
            Cache::put($key, $data, now()->addMinutes($probe->failures() === 0 ? $minutes : 1));
        }

        $detected = DetectedServer::fromArray($data);

        // Outside the cache so a deleted mapping is recreated and an automatic Unknown one is upgraded.
        if ($server->egg_id !== null) {
            // SECURITY: a mapping counts for every server of the egg, so one server's files or startup never enable it.
            $isMinecraft = $this->rules->isMinecraftEgg($this->metadata->eggFacts($server));
            $this->mappings->createIfMissing((int) $server->egg_id, $isMinecraft ? $detected->software : ServerSoftware::Unknown);
        }

        // Applied after the cache so an admin's edit takes effect at once.
        $result = $this->applyAdminMapping($server, $detected);

        return $callerMayReadFiles ? $result : $result->withoutPrivateData();
    }

    /** Drops the cached result, e.g. after the server software was changed. */
    public function forget(Server $server): void
    {
        Cache::forget(CacheKeys::detection((int) $server->id, (int) $server->egg_id));
    }

    private function build(Server $server, DirectoryProbe $probe): DetectedServer
    {
        $facts = $this->metadata->facts($server);
        $software = $this->rules->match($facts, fn (string $path): bool => $probe->exists($path));

        // Only read files that the one-time listings showed to exist.
        $values = $probe->exists(DetectionRules::SERVER_PROPERTIES) ? $this->properties->read($server) : [];
        $history = $probe->exists(DetectionRules::VERSION_HISTORY) ? $this->versions->fromVersionHistory($server) : null;
        $fileVersion = $history ?? $this->properties->version($values);
        $publicVersion = $this->metadata->versionFromVariables($server);

        if ($probe->failures() > 0) {
            // Detection must keep working without file access; one line per run, ids only (plan 2.5).
            Log::channel(config('minepilot.log_channel'))->info('minepilot detection could not list some folders', ['server_id' => $server->id, 'folders' => $probe->failures()]);
        }

        return new DetectedServer(
            $software,
            $software->edition(),
            $history ?? $publicVersion ?? $fileVersion, // the variable only counts at the next install; the history says what runs
            $history !== null || ($publicVersion === null && $fileVersion !== null),
            $this->properties->allowList($values),
            $publicVersion,
        );
    }

    private function applyAdminMapping(Server $server, DetectedServer $detected): DetectedServer
    {
        $mapping = $server->egg_id === null ? null : $this->mappings->find((int) $server->egg_id);

        // An admin's choice (detected_automatically = false) wins over the automatic result.
        return $mapping !== null && ! $mapping->detected_automatically
            ? $detected->withSoftware($mapping->software, $mapping->edition)
            : $detected;
    }
}
